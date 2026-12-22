<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\RiskScoringService;
use App\Models\District;
use App\Models\DistrictRiskAssessment;
use Carbon\Carbon;
use Illuminate\Support\Str;

class AssessDistrictRisks extends Command
{
    protected $signature = 'risk:assess 
                            {district? : District name or ID (optional - runs all if omitted)}
                            {--date= : Assessment date (default: today)}
                            {--days=30 : Days to analyze for temporal data}
                            {--force : Force recalculation even if assessment exists}';

    protected $description = 'Calculate compound risk assessments for districts';

    public function handle(RiskScoringService $scoringService)
    {
        $this->info('🧠 District Risk Assessment Engine');
        $this->line('═══════════════════════════════════════════════════════════');

        $assessmentDate = $this->option('date') 
            ? Carbon::parse($this->option('date'))
            : Carbon::today();
        
        $daysAnalyzed = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($daysAnalyzed === false) {
            $this->error('Days must be a positive integer.');

            return self::INVALID;
        }
        $force = $this->option('force');

        $this->info("📅 Assessment Date: {$assessmentDate->format('Y-m-d')}");
        $this->info("📊 Analysis Window: {$daysAnalyzed} days");
        $this->newLine();

        // Get districts to assess
        $districtInput = $this->argument('district');
        
        $eligible = District::query()->operational();

        if ($districtInput) {
            $district = Str::isUuid($districtInput)
                ? $eligible->find($districtInput)
                : $eligible->where('name', 'like', "%{$districtInput}%")->first();

            if (!$district) {
                $this->error("❌ District not found: {$districtInput}");
                return 1;
            }

            $districts = collect([$district]);
        } else {
            $districts = $eligible->get();
            $this->info("📍 Assessing all districts ({$districts->count()} total)");
            $this->newLine();
        }

        // Progress bar
        $bar = $this->output->createProgressBar($districts->count());
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %message%');

        $critical = [];
        $results = [
            'assessed' => 0,
            'insufficient' => 0,
            'skipped' => 0,
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
            'errors' => 0,
        ];

        foreach ($districts as $district) {
            $bar->setMessage("Assessing {$district->name}...");

            try {
                // Check if assessment already exists
                if (!$force) {
                    $existing = DistrictRiskAssessment::where('district_id', $district->id)
                        ->whereDate('assessment_date', $assessmentDate->toDateString())
                        ->first();

                    if ($existing) {
                        if ($existing->risk_level === null) {
                            $results['insufficient']++;
                            $this->newLine();
                            $this->warn("{$district->name}: {$existing->explanation} (existing, use --force to retry)");
                        } else {
                            $results['skipped']++;
                        }
                        $bar->advance();
                        continue;
                    }
                }

                // Calculate assessment
                $assessment = $scoringService->assessDistrict($district, $assessmentDate, $daysAnalyzed);

                if ($assessment->risk_level === null) {
                    $results['insufficient']++;
                    $this->newLine();
                    $this->warn("{$district->name}: {$assessment->explanation}");
                } else {
                    $results['assessed']++;
                    $results[$assessment->risk_level]++;
                    if ($assessment->risk_level === 'critical') {
                        $critical[] = [$district->name, $assessment->composite_score];
                    }
                }

                $bar->advance();

            } catch (\Throwable $e) {
                $results['errors']++;
                $this->newLine();
                $this->error("Error assessing {$district->name} (".get_class($e).").");
                $bar->advance();
            }
        }

        $bar->finish();
        $this->newLine(2);

        // Summary
        $this->line('═══════════════════════════════════════════════════════════');
        $this->info('📊 ASSESSMENT SUMMARY');
        $this->line('═══════════════════════════════════════════════════════════');
        $this->line("Districts Assessed:  {$results['assessed']}");
        $this->line("Insufficient evidence: {$results['insufficient']}");
        $this->line("Skipped (existing):  {$results['skipped']}");
        
        if ($results['errors'] > 0) {
            $this->line("Errors:              {$results['errors']}");
        }

        $this->newLine();
        $this->line('Risk Level Distribution:');
        $this->line("  🔴 Critical:  {$results['critical']}");
        $this->line("  🟠 High:      {$results['high']}");
        $this->line("  🟡 Medium:    {$results['medium']}");
        $this->line("  🟢 Low:       {$results['low']}");

        foreach ($critical as [$name, $score]) {
            $this->warn("Critical: {$name} (Score: {$score}/10)");
        }

        if ($results['errors'] || $results['insufficient']) {
            $this->warn('Assessment incomplete. Review errors and missing evidence.');

            return self::FAILURE;
        }

        $this->info('Risk assessment complete!');

        return self::SUCCESS;
    }
}
