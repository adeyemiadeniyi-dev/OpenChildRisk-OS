# Experimental risk calculations

The conceptual combination of hazard, vulnerability, exposure and capacity is a design goal. Two distinct paths exist today.

- Laravel calls the [FastAPI service](../services/risk-engine-python/main.py) for a [cholera simulation](../services/risk-engine-python/engines/cholera.py) using district identity, rainfall, temperature, sanitation and under-five population. Laravel persists the result. The fixed Mora example returns 8.4/10 and 420. These are regression fixtures, not a probability or a count of observed cases.
- The [Laravel district assessment](../services/app-laravel/app/Services/RiskScoringService.php) combines climate (30%), conflict (25%), vulnerability (30%) and access (15%). These are model assumptions. The [CHIRPS rules](../services/app-laravel/app/Services/ChirpsService.php) are another distinct hazard calculation.

## Reading the Mora result

The [fixed example](PILOT-CAMEROON.md) combines rainfall (40%), sanitation gap (40%) and temperature (20%). The Python classifier uses High from 7, Medium from 4 and Low below 4. The illustrative under-five estimate multiplies the scenario population by the score divided by 20. For 1,000 children and 8.4 points this gives 420.

The [dashboard bands](../services/app-laravel/app/Http/Controllers/DashboardController.php) use Critical from 8, High from 6, Medium from 4 and Low from 0. A missing score remains unavailable. The simulated Mora result does not set a district band. Sample alert cards have separate example severities.

## Compound assessment evidence (v1.0-evidence1)

Only eligible districts enter this path. The Nigerian map, dashboard risk scores and Python simulation are separate. This change preserves the compound weights, category thresholds and formulas for supported inputs.

| Component | Minimum input checks |
| --- | --- |
| Climate | At least one observation with nonnegative rainfall. A missing or invalid rainfall value withholds this component. |
| Conflict | At least one active event with positive temporal weight. Require valid severity and source confidence for each event. An empty event query cannot distinguish a quiet period from absent reporting. |
| Vulnerability | WASH and sanitation proportions in [0, 1], nonnegative integer population and positive area. |
| Access | A recognised level and both access flags from an assessment within the 90-day lookback, no later than the assessment day or current time. |

A recorded zero is a value. For example, zero rainfall is a dry observation. An absent rainfall observation is unknown. Component coverage is the number of usable components divided by four. It does not measure the fraction of observed days, reporting quality or predictive accuracy. Confidence remains null even at four of four until calibrated independently.

When any component is unavailable, store its reason in the component factors, retain the usable components and return **Insufficient evidence**. Withhold the composite score, level, population estimate, recommendation and interventions. Do not reweight the remaining components. The command counts these rows separately and returns a nonzero status for incomplete runs or execution failures. Existing incomplete rows require an explicit reviewed recomputation with `--force` after data is corrected.

### Migration and recovery

Apply the new migration before running this code in an isolated environment. Existing v1.0 rows remain unchanged and their legacy confidence values are not calibrated. Do not interpret an existing row skipped by the command as a revalidated result. A forced reassessment replaces the existing district/day result, including clearing unsupported prior recommendations. Preserve a backup before any authorised data migration. The down migration refuses to fabricate values if nulls prevent restoration of the old constraints.

Run `vendor/bin/phpunit --filter DistrictEvidenceTest` from the Laravel application with an isolated test configuration. The feature tests use an in-memory SQLite database. Verify migration, repeat assessment and rollback separately on disposable PostgreSQL before release.

## Outstanding Phase 2 findings

1. Calibrate confidence independently and verify source coverage. The component checks alone cannot establish full reporting.
2. Partial periods and duplicate rainfall dates can distort anomalies against a full-period expectation.
3. Adjacent rows can span gaps rather than 48 hours. Current rule ordering makes the Medium category unreachable.
4. The Python score/20 exposure heuristic and separate population-based estimates lack outcome calibration. Do not interpret them as measured children affected.
5. Source, quality, freshness, simulation status and transformations do not reliably follow the evidence through scoring, storage and presentation.

Independent validation needs defined outcomes, denominators, representative observations, coverage and temporal checks, calibration and reproducible evidence lineage. No geography should use these outputs for operational decisions on the basis of software tests alone.
