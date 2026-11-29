<?php

declare(strict_types=1);

$cloverFile = $argv[1] ?? 'coverage.xml';
$label = $argv[2] ?? '';
$composerFile = $argv[3] ?? 'composer.json';

if (!is_file($cloverFile)) {
    fwrite(STDERR, sprintf("Coverage file not found: %s\n", $cloverFile));
    exit(1);
}

$xml = simplexml_load_file($cloverFile);
if ($xml === false || !isset($xml->project->metrics)) {
    fwrite(STDERR, sprintf("Failed to parse Clover XML: %s\n", $cloverFile));
    exit(1);
}

$namespacePrefixes = [];
if (is_file($composerFile)) {
    $composerRaw = file_get_contents($composerFile);
    $composerData = is_string($composerRaw) ? json_decode($composerRaw, true) : null;
    $psr4 = is_array($composerData) ? ($composerData['autoload']['psr-4'] ?? []) : [];
    if (is_array($psr4)) {
        $namespacePrefixes = array_values(array_filter(array_keys($psr4), 'is_string'));
        usort(
            $namespacePrefixes,
            static fn (string $left, string $right): int => strlen($right) <=> strlen($left)
        );
    }
}

$stripNamespacePrefix = static function (string $className) use ($namespacePrefixes): string {
    foreach ($namespacePrefixes as $prefix) {
        if ($prefix !== '' && str_starts_with($className, $prefix)) {
            return substr($className, strlen($prefix));
        }
    }

    return $className;
};

$formatPercent = static fn (int $covered, int $total): float => $total > 0 ? ($covered / $total) * 100.0 : 100.0;
$statusIcon = static fn (float $percent): string => match (true) {
    $percent >= 95.0 => '🟢',
    $percent >= 80.0 => '🟡',
    default => '🔴',
};

$projectMetrics = $xml->project->metrics;
$totalStatements = (int)$projectMetrics['statements'];
$coveredStatements = (int)$projectMetrics['coveredstatements'];
$totalMethods = (int)$projectMetrics['methods'];
$coveredMethods = (int)$projectMetrics['coveredmethods'];

$classes = [];
foreach ($xml->xpath('//class') ?: [] as $classNode) {
    $metrics = $classNode->metrics;
    if ($metrics === null) {
        continue;
    }

    $name = (string)$classNode['name'];
    $shortName = $stripNamespacePrefix($name);
    $statements = (int)$metrics['statements'];
    $covered = (int)$metrics['coveredstatements'];
    $methods = (int)$metrics['methods'];
    $coveredMethodCount = (int)$metrics['coveredmethods'];
    $linePercent = $formatPercent($covered, $statements);
    $methodPercent = $formatPercent($coveredMethodCount, $methods);

    $classes[] = [
        'name' => $shortName,
        'methods' => $methods,
        'coveredMethods' => $coveredMethodCount,
        'methodPercent' => $methodPercent,
        'statements' => $statements,
        'coveredStatements' => $covered,
        'linePercent' => $linePercent,
    ];
}

usort($classes, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));

$totalClasses = count($classes);
$fullyCoveredClasses = count(array_filter(
    $classes,
    static fn (array $class): bool => $class['coveredStatements'] === $class['statements']
        && $class['coveredMethods'] === $class['methods']
));

$linePercent = $formatPercent($coveredStatements, $totalStatements);
$methodPercent = $formatPercent($coveredMethods, $totalMethods);
$classPercent = $formatPercent($fullyCoveredClasses, $totalClasses);

$heading = $label !== '' ? sprintf('## 📊 Code Coverage Report (%s)', $label) : '## 📊 Code Coverage Report';

$output = [];
$output[] = $heading;
$output[] = '';
$output[] = '| Metric | Coverage | Covered / Total | Status |';
$output[] = '| --- | ---: | ---: | :---: |';
$output[] = sprintf(
    '| **Lines** | %.2f%% | %d / %d | %s |',
    $linePercent,
    $coveredStatements,
    $totalStatements,
    $statusIcon($linePercent)
);
$output[] = sprintf(
    '| **Methods** | %.2f%% | %d / %d | %s |',
    $methodPercent,
    $coveredMethods,
    $totalMethods,
    $statusIcon($methodPercent)
);
$output[] = sprintf(
    '| **Classes** | %.2f%% | %d / %d | %s |',
    $classPercent,
    $fullyCoveredClasses,
    $totalClasses,
    $statusIcon($classPercent)
);
$output[] = '';

$hasUncovered = $coveredStatements < $totalStatements || $coveredMethods < $totalMethods;
$output[] = $hasUncovered ? '<details open>' : '<details>';
$output[] = sprintf('<summary>Per-class breakdown (%d classes)</summary>', $totalClasses);
$output[] = '';
$output[] = '| Class | Methods | Lines | Status |';
$output[] = '| --- | ---: | ---: | :---: |';

foreach ($classes as $class) {
    $output[] = sprintf(
        '| `%s` | %.2f%% (%d/%d) | %.2f%% (%d/%d) | %s |',
        $class['name'],
        $class['methodPercent'],
        $class['coveredMethods'],
        $class['methods'],
        $class['linePercent'],
        $class['coveredStatements'],
        $class['statements'],
        $statusIcon($class['linePercent'])
    );
}

$output[] = '';
$output[] = '</details>';

echo implode("\n", $output) . "\n";
