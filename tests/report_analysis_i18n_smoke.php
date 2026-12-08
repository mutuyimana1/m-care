<?php
require_once __DIR__ . '/../inc/report_analysis.php';

$failures = [];
$findings = [
    'reported_symptoms' => ['Severe headache'],
    'self_described_severity' => 'severe',
    'symptom_pattern' => 'comes_goes',
    'worsening_reported' => true,
    'care_already_sought' => false,
    'measurements_entered' => ['temperature 38 °C', 'blood pressure 120/80'],
    'catalogue_max_weight' => 3,
    'additional_description_excerpt' => 'The original patient wording stays unchanged.',
    'prior_reports_reviewed' => 2,
    'previously_reported_selected_symptoms' => ['Severe headache'],
    'information_not_provided' => ['onset time'],
    'summary_kind' => 'structured_intake_only',
];
$translations = ['Severe headache' => 'Kubabara umutwe cyane'];
$english = mcare_format_report_analysis_summary($findings, 'MC-123', $translations, 'en');
$kinyarwanda = mcare_format_report_analysis_summary($findings, 'MC-123', $translations, 'rw');

if (!str_contains($english, 'Automated intake summary for report MC-123.')) $failures[] = 'English summary header';
if (!str_contains($english, 'The original patient wording stays unchanged.')) $failures[] = 'English preserves original note';
if (!str_contains($kinyarwanda, 'Incamake yakozwe na sisitemu kuri raporo MC-123.')) $failures[] = 'Kinyarwanda summary header';
if (!str_contains($kinyarwanda, 'Kubabara umutwe cyane')) $failures[] = 'Kinyarwanda symptom names';
if (!str_contains($kinyarwanda, 'ubushyuhe 38')) $failures[] = 'Kinyarwanda measurements';
if (!str_contains($kinyarwanda, 'The original patient wording stays unchanged.')) $failures[] = 'Kinyarwanda preserves original note';
if (mcare_format_report_analysis_summary([], 'MC-123', [], 'rw') !== '') $failures[] = 'Unsupported analysis returns no localized summary';

if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "Report-analysis localization checks passed.\n";
