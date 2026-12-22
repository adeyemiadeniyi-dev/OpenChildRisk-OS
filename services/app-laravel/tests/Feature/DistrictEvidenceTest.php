<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\DistrictRiskAssessment;
use App\Services\RiskScoringService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DistrictEvidenceTest extends TestCase
{
    private District $district;
    private const DAY = '2026-08-09';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'evidence', 'database.connections.evidence' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
        $this->travelTo(Carbon::parse(self::DAY.' 12:00:00'));
        Schema::create('districts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('country_id');
            $table->string('name');
            $table->boolean('active');
            $table->string('code')->nullable();
            foreach (['population', 'area_sq_km', 'wash_coverage', 'sanitation_coverage'] as $field) {
                $table->float($field)->nullable();
            }
        });
        Schema::create('climate_observations', function (Blueprint $table) {
            $table->uuid('district_id');
            $table->date('observation_date');
            $table->float('rainfall_mm')->nullable();
        });
        Schema::create('conflict_events', function (Blueprint $table) {
            $table->uuid('district_id');
            $table->uuid('country_id');
            $table->string('status');
            $table->date('event_date');
            $table->float('severity_score')->nullable();
            $table->float('source_confidence')->nullable();
            $table->string('source_provider');
            $table->uuid('conflict_category_id')->nullable();
            $table->json('metadata')->nullable();
            $table->json('cross_source_matches')->nullable();
            $table->integer('fatalities')->nullable();
        });
        Schema::create('district_access_constraints', function (Blueprint $table) {
            $table->uuid('district_id');
            $table->timestamp('assessed_at');
            $table->string('access_level');
            $table->boolean('road_access')->nullable();
            $table->boolean('humanitarian_access')->nullable();
            $table->string('security_risk_level')->nullable();
        });
        foreach (['2026_05_14_000502_create_district_risk_assessments_table',
            '2026_12_19_000001_allow_unscored_district_assessments'] as $file) {
            (require database_path("migrations/{$file}.php"))->up();
        }
        DB::table('districts')->insert([
            'id' => (string) Str::uuid(), 'country_id' => (string) Str::uuid(),
            'name' => 'Mora', 'active' => true,
        ]);
        $this->district = District::firstOrFail();
    }

    private function supplyEvidence(): void
    {
        $id = $this->district->id;
        DB::table('districts')->where('id', $id)->update([
            'wash_coverage' => 1, 'sanitation_coverage' => 1, 'area_sq_km' => 10, 'population' => 0,
        ]);
        DB::table('climate_observations')->insert([
            'district_id' => $id, 'observation_date' => self::DAY, 'rainfall_mm' => 4,
        ]);
        DB::table('conflict_events')->insert([
            'district_id' => $id, 'country_id' => $this->district->country_id, 'event_date' => self::DAY,
            'status' => 'active', 'source_provider' => 'fixture', 'severity_score' => 0, 'source_confidence' => 1,
        ]);
        DB::table('district_access_constraints')->insert([
            'district_id' => $id, 'assessed_at' => self::DAY.' 08:00:00',
            'access_level' => 'full', 'road_access' => true, 'humanitarian_access' => true,
        ]);
    }

    private function assess(): DistrictRiskAssessment
    {
        return (new RiskScoringService)->assessDistrict($this->district, Carbon::parse(self::DAY), 1)->refresh();
    }

    public function test_no_evidence_cannot_become_low_risk_or_full_confidence(): void
    {
        $row = $this->assess();
        $this->assertSame('Insufficient evidence', $row->risk_summary);
        $this->assertSame(0.0, $row->data_completeness);
        $this->assertSame([], $row->data_sources);
        $this->assertSame([], $row->primary_drivers);
        foreach (['climate_score', 'conflict_score', 'vulnerability_score', 'access_score',
            'risk_level', 'composite_score', 'confidence_score', 'recommendation_level',
            'recommended_interventions', 'population_at_risk'] as $field) {
            $this->assertNull($row->$field, $field);
        }
        $this->assertFalse($row->requiresImmediateAction());
        $this->assertStringContainsString('wash_coverage', $row->vulnerability_factors['message']);
    }

    public function test_zero_is_observed_and_complete_does_not_mean_confident(): void
    {
        $this->supplyEvidence();
        $row = $this->assess();
        $this->assertSame(0.0, $row->composite_score);
        $this->assertSame('low', $row->risk_level);
        $this->assertSame(1.0, $row->data_completeness);
        $this->assertNull($row->confidence_score);

        DB::table('districts')->update(['wash_coverage' => 0, 'sanitation_coverage' => 0]);
        DB::table('climate_observations')->update(['rainfall_mm' => 0]);
        $updated = $this->assess();
        $this->assertSame(7.0, $updated->vulnerability_score);
        $this->assertSame(10.0, $updated->climate_score);
        $this->assertEqualsWithDelta(5.1, $updated->composite_score, 0.0001);
        $this->assertSame('medium', $updated->risk_level);
        $this->assertSame($row->id, $updated->id);
        $this->assertNotEmpty($updated->recommended_interventions);

        DB::table('districts')->update(['area_sq_km' => 0]);
        $retry = $this->assess();
        $this->assertSame($row->id, $retry->id);
        $this->assertSame(0.75, $retry->data_completeness);
        $this->assertNull($retry->recommendation_level);
        $this->assertNull($retry->recommended_interventions);
        $this->assertNull($retry->risk_level);
        $this->assertNull($retry->composite_score);
        $this->assertSame(1, DistrictRiskAssessment::count());
    }

    public function test_unavailable_fields_remove_only_their_component_from_coverage(): void
    {
        $this->supplyEvidence();
        foreach ([
            ['districts', 'wash_coverage', null, 'vulnerability'],
            ['districts', 'sanitation_coverage', 1.2, 'vulnerability'],
            ['districts', 'population', null, 'vulnerability'],
            ['climate_observations', 'rainfall_mm', null, 'climate'],
            ['conflict_events', 'severity_score', null, 'conflict'],
            ['conflict_events', 'source_confidence', null, 'conflict'],
            ['district_access_constraints', 'assessed_at', '2025-01-01', 'access'],
            ['district_access_constraints', 'assessed_at', '2026-08-10', 'access'],
            ['district_access_constraints', 'road_access', null, 'access'],
            ['district_access_constraints', 'access_level', 'unknown', 'access'],
        ] as [$table, $field, $bad, $component]) {
            $original = DB::table($table)->value($field);
            DB::table($table)->update([$field => $bad]);
            $row = $this->assess();
            $this->assertSame(0.75, $row->data_completeness, $field);
            $this->assertNotContains($component, $row->data_sources);
            $this->assertNull($row->composite_score);
            DB::table($table)->update([$field => $original]);
        }
    }

    public function test_command_distinguishes_missing_evidence_from_execution_failure(): void
    {
        $args = ['district' => 'Mora', '--days' => '1'];
        $this->artisan('risk:assess', $args)->expectsOutputToContain('Insufficient evidence: 1')->assertFailed();
        $this->artisan('risk:assess', $args)->assertFailed();
        $this->supplyEvidence();
        $this->artisan('risk:assess', $args + ['--force' => true])->assertSuccessful();
        $this->mock(RiskScoringService::class)->shouldReceive('assessDistrict')->once()->andThrow(new \RuntimeException('fixture'));
        $this->artisan('risk:assess', $args + ['--force' => true])->expectsOutputToContain('Errors:')->assertFailed();
        $this->artisan('risk:assess', ['--days' => '0'])->assertExitCode(2);
    }

    public function test_pilot_district_still_fails_before_any_assessment(): void
    {
        DB::table('districts')->update(['code' => 'NG-GRID3-113']);
        $this->expectException(\DomainException::class);
        $this->assess();
    }
}
