<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', [
    'file:',
    'format:',
    'source:',
    'url:',
    'license:',
    'license-url:',
    'version::',
    'dry-run'
]);

foreach (['file', 'format', 'source', 'url', 'license'] as $required) {
    if (empty($options[$required]) || !is_string($options[$required])) {
        fwrite(STDERR, "Missing required --{$required} option.\n");
        exit(2);
    }
}

$format = strtolower($options['format']);
$supportedFormats = ['csv', 'tsv', 'json', 'sql', 'rbmt'];
if (!in_array($format, $supportedFormats, true)) {
    fwrite(STDERR, 'Supported formats: ' . implode(', ', $supportedFormats) . "\n");
    exit(2);
}

try {
    $records = [];
    $contentHash = '';
    $resourcePath = realpath($options['file']);
    if ($resourcePath === false) {
        throw new RuntimeException('Input path does not exist.');
    }

    if ($format === 'rbmt') {
        if (!is_dir($resourcePath)) {
            throw new RuntimeException('RBMT format expects a directory containing eng.txt and kinya.txt.');
        }
        $englishPath = $resourcePath . DIRECTORY_SEPARATOR . 'eng.txt';
        $kinyarwandaPath = $resourcePath . DIRECTORY_SEPARATOR . 'kinya.txt';
        if (!is_readable($englishPath) || !is_readable($kinyarwandaPath)) {
            throw new RuntimeException('Both eng.txt and kinya.txt must be readable.');
        }
        $english = file($englishPath, FILE_IGNORE_NEW_LINES);
        $kinyarwanda = file($kinyarwandaPath, FILE_IGNORE_NEW_LINES);
        if ($english === false || $kinyarwanda === false || count($english) !== count($kinyarwanda)) {
            throw new RuntimeException('English and Kinyarwanda files must have the same number of lines.');
        }
        $contentHash = hash('sha256', file_get_contents($englishPath) . "\0" . file_get_contents($kinyarwandaPath));
        foreach ($english as $index => $meaning) {
            $meaning = trim($meaning);
            $forms = preg_split('/\s*::\s*/u', trim($kinyarwanda[$index]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($meaning === '' || !$forms) {
                continue;
            }
            foreach ($forms as $form) {
                $form = trim($form);
                if ($form === '') {
                    continue;
                }
                if (preg_match('/\s/u', $form)) {
                    $records[] = [
                        'record_type' => 'sentence',
                        'kiny_text' => rtrim($form, ".!?"),
                        'english_text' => $meaning,
                        'example_type' => 'phrase'
                    ];
                } else {
                    $records[] = [
                        'record_type' => 'vocabulary',
                        'kiny_word' => rtrim($form, ".!?"),
                        'english_meaning' => $meaning,
                        'part_of_speech' => null,
                        'category' => 'rbmt_wordlist'
                    ];
                }
            }
        }
    } else {
        if (!is_file($resourcePath) || !is_readable($resourcePath)) {
            throw new RuntimeException('Input must be a readable file.');
        }
        $contents = file_get_contents($resourcePath);
        if ($contents === false) {
            throw new RuntimeException('Could not read the input file.');
        }
        $contentHash = hash('sha256', $contents);
        if ($format === 'json') {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            $records = normalizeJsonRecords($decoded);
        } elseif ($format === 'csv' || $format === 'tsv') {
            $records = readDelimitedRecords($resourcePath, $format === 'csv' ? ',' : "\t");
        } else {
            $records = parseSqlRecords($contents);
        }
    }

    if (!$records) {
        throw new RuntimeException('No importable records were found.');
    }

    $counts = array_count_values(array_map(
        static fn(array $record): string => (string)($record['record_type'] ?? ''),
        $records
    ));
    if (isset($options['dry-run'])) {
        echo 'Validated ' . count($records) . ' records: ' . json_encode($counts, JSON_UNESCAPED_UNICODE) . "\n";
        echo "Dry run only; database was not changed.\n";
        exit(0);
    }

    require_once dirname(__DIR__) . '/inc/connect.php';
    echo 'Validated ' . count($records) . ' records: ' . json_encode($counts, JSON_UNESCAPED_UNICODE) . "\n";

    $existing = $db->prepare('SELECT source_id FROM tbl_kiny_import_sources WHERE content_sha256 = ?');
    $existing->execute([$contentHash]);
    $existingId = $existing->fetchColumn();
    if ($existingId !== false) {
        echo "This exact resource content was already imported as source #{$existingId}; no changes made.\n";
        exit(0);
    }

    $db->beginTransaction();
    $sourceInsert = $db->prepare(
        'INSERT INTO tbl_kiny_import_sources
         (source_name, source_url, source_version, license_name, license_url, attribution,
          content_sha256, record_counts, imported_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)'
    );
    $sourceInsert->execute([
        $options['source'],
        $options['url'],
        $options['version'] ?? null,
        $options['license'],
        $options['license-url'] ?? null,
        $options['source'],
        $contentHash,
        json_encode($counts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
    ]);
    $sourceId = (int)$db->lastInsertId();

    $inserted = ['vocabulary' => 0, 'grammar' => 0, 'verb_form' => 0, 'sentence' => 0];
    foreach ($records as $record) {
        $kind = (string)($record['record_type'] ?? 'vocabulary');
        insertRecord($db, $kind, $record, $sourceId, $options['url'], $inserted);
    }

    $db->commit();
    echo 'Imported source #' . $sourceId . ': ' . json_encode($inserted, JSON_UNESCAPED_UNICODE) . "\n";
    echo "All imported records are pending native-speaker review.\n";
} catch (Throwable $error) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Import failed: ' . $error->getMessage() . "\n");
    exit(1);
}

function normalizeJsonRecords(mixed $decoded): array
{
    if (!is_array($decoded)) {
        throw new RuntimeException('JSON import must be an array or an object containing records.');
    }
    $records = [];
    if (isListArray($decoded)) {
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                throw new RuntimeException('Each JSON record must be an object.');
            }
            $records[] = $row;
        }
        return $records;
    }
    foreach (['vocabulary' => 'vocabulary', 'grammar' => 'grammar', 'verb_forms' => 'verb_form', 'sentences' => 'sentence'] as $key => $type) {
        if (!isset($decoded[$key])) {
            continue;
        }
        if (!is_array($decoded[$key])) {
            throw new RuntimeException("JSON property {$key} must be an array.");
        }
        foreach ($decoded[$key] as $row) {
            if (!is_array($row)) {
                throw new RuntimeException("Every {$key} record must be an object.");
            }
            $row['record_type'] = $type;
            $records[] = $row;
        }
    }
    if (!$records) {
        throw new RuntimeException('JSON object must contain vocabulary, grammar, verb_forms, or sentences.');
    }
    return $records;
}

function readDelimitedRecords(string $path, string $delimiter): array
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Could not open delimited input.');
    }
    try {
        $headers = fgetcsv($handle, 0, $delimiter, '"', '\\');
        if (!$headers) {
            throw new RuntimeException('Delimited input must have a header row.');
        }
        $headers = array_map(static fn($header): string => trim((string)$header), $headers);
        $records = [];
        while (($values = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            if (count($values) !== count($headers)) {
                throw new RuntimeException('A delimited row has a different number of values than the header.');
            }
            $row = array_combine($headers, $values);
            if ($row === false) {
                throw new RuntimeException('Could not map delimited row headers.');
            }
            $records[] = $row;
        }
        return $records;
    } finally {
        fclose($handle);
    }
}

function isListArray(array $value): bool
{
    return $value === [] || array_keys($value) === range(0, count($value) - 1);
}

function parseSqlRecords(string $contents): array
{
    $statements = splitSqlStatements($contents);
    $records = [];
    $tableTypes = [
        'tbl_kiny_vocabulary' => 'vocabulary',
        'tbl_kiny_grammar' => 'grammar',
        'tbl_kiny_verb_forms' => 'verb_form',
        'tbl_kiny_sentence_examples' => 'sentence'
    ];
    foreach ($statements as $statement) {
        if (trim($statement) === '') {
            continue;
        }
        if (!preg_match(
            '/^\s*INSERT\s+INTO\s+`?(tbl_kiny_vocabulary|tbl_kiny_grammar|tbl_kiny_verb_forms|tbl_kiny_sentence_examples)`?\s*\(([^()]*)\)\s*VALUES\s*(.+)\s*$/is',
            $statement,
            $match
        )) {
            throw new RuntimeException('SQL files may contain only INSERT INTO supported language tables ... VALUES statements.');
        }
        $columns = array_map(static fn(string $column): string => trim($column, " \t\n\r\0\x0B`"), explode(',', $match[2]));
        $tuples = parseSqlTuples($match[3]);
        foreach ($tuples as $tuple) {
            if (count($tuple) !== count($columns)) {
                throw new RuntimeException('SQL INSERT column and value counts do not match.');
            }
            $records[] = array_merge(['record_type' => $tableTypes[$match[1]]], array_combine($columns, $tuple));
        }
    }
    return $records;
}

function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $quoted = false;
    $escaped = false;
    $length = strlen($sql);
    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        if ($quoted) {
            $buffer .= $char;
            if ($escaped) {
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === "'") {
                if (($sql[$i + 1] ?? '') === "'") {
                    $buffer .= $sql[++$i];
                } else {
                    $quoted = false;
                }
            }
        } elseif ($char === "'") {
            $quoted = true;
            $buffer .= $char;
        } elseif ($char === ';') {
            $statements[] = trim($buffer);
            $buffer = '';
        } else {
            $buffer .= $char;
        }
    }
    if ($quoted) {
        throw new RuntimeException('SQL input contains an unterminated string.');
    }
    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }
    return $statements;
}

function parseSqlTuples(string $values): array
{
    $tuples = [];
    $length = strlen($values);
    $position = 0;
    while ($position < $length) {
        skipSqlWhitespace($values, $position);
        if ($position >= $length) {
            break;
        }
        if ($values[$position] !== '(') {
            throw new RuntimeException('SQL values must be simple parenthesized literal tuples.');
        }
        $position++;
        $tuple = [];
        while (true) {
            skipSqlWhitespace($values, $position);
            if ($position >= $length) {
                throw new RuntimeException('SQL tuple is not closed.');
            }
            if ($values[$position] === "'") {
                $tuple[] = readSqlString($values, $position);
            } else {
                $start = $position;
                while ($position < $length && $values[$position] !== ',' && $values[$position] !== ')') {
                    $position++;
                }
                $literal = trim(substr($values, $start, $position - $start));
                if (strcasecmp($literal, 'NULL') === 0) {
                    $tuple[] = null;
                } elseif (preg_match('/^-?\d+(?:\.\d+)?$/', $literal)) {
                    $tuple[] = $literal;
                } else {
                    throw new RuntimeException('SQL values may contain only quoted strings, numbers, or NULL.');
                }
            }
            skipSqlWhitespace($values, $position);
            if (($values[$position] ?? '') === ',') {
                $position++;
                continue;
            }
            if (($values[$position] ?? '') === ')') {
                $position++;
                $tuples[] = $tuple;
                break;
            }
            throw new RuntimeException('SQL tuple has invalid separators.');
        }
        skipSqlWhitespace($values, $position);
        if ($position < $length && $values[$position] === ',') {
            $position++;
        } elseif ($position < $length) {
            throw new RuntimeException('SQL INSERT contains unsupported trailing syntax.');
        }
    }
    return $tuples;
}

function readSqlString(string $input, int &$position): string
{
    $position++;
    $value = '';
    $length = strlen($input);
    while ($position < $length) {
        $char = $input[$position++];
        if ($char === '\\') {
            if ($position >= $length) {
                throw new RuntimeException('SQL string ends with an incomplete escape.');
            }
            $escaped = $input[$position++];
            $value .= match ($escaped) {
                '0' => "\0",
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'Z' => "\x1a",
                default => $escaped
            };
        } elseif ($char === "'") {
            if (($input[$position] ?? '') === "'") {
                $value .= "'";
                $position++;
            } else {
                return $value;
            }
        } else {
            $value .= $char;
        }
    }
    throw new RuntimeException('SQL string is not closed.');
}

function skipSqlWhitespace(string $input, int &$position): void
{
    $length = strlen($input);
    while ($position < $length && ctype_space($input[$position])) {
        $position++;
    }
}

function insertRecord(PDO $db, string $kind, array $record, int $sourceId, string $sourceUrl, array &$counts): void
{
    $aliases = ['word' => 'kiny_word', 'meaning' => 'english_meaning', 'type' => 'record_type'];
    foreach ($aliases as $from => $to) {
        if (array_key_exists($from, $record) && !array_key_exists($to, $record)) {
            $record[$to] = $record[$from];
        }
    }
    unset($record['record_type'], $record['type']);
    $fields = match ($kind) {
        'vocabulary' => ['kiny_word','english_meaning','part_of_speech','noun_class','plural_form','singular_form','verb_root','pronunciation_guide','example_kiny','example_en','word_breakdown','related_words','synonyms','antonyms','common_mistakes','usage_notes','explanation_kiny','explanation_en','category','difficulty_level'],
        'grammar' => ['category','subcategory','title_en','title_kiny','structure_pattern','explanation_en','explanation_kiny','example_kiny','example_en','word_breakdown','related_rules','common_mistakes','difficulty_level','sort_order'],
        'verb_form' => ['lemma','verb_root','tense','person','form','english_meaning','example_kiny','example_en'],
        'sentence' => ['kiny_text','english_text','example_type','notes'],
        default => throw new RuntimeException("Unsupported record type: {$kind}")
    };
    $unknown = array_diff(array_keys($record), $fields);
    if ($unknown) {
        throw new RuntimeException('Unsupported fields for ' . $kind . ': ' . implode(', ', $unknown));
    }

    foreach ($record as $field => $value) {
        if (is_array($value) || is_object($value)) {
            throw new RuntimeException("Field {$field} must be a scalar value.");
        }
        if (is_string($value)) {
            $record[$field] = trim($value);
        }
    }

    if ($kind === 'vocabulary') {
        if (empty($record['kiny_word']) || empty($record['english_meaning'])) {
            throw new RuntimeException('Vocabulary records need kiny_word and english_meaning.');
        }
        $record['source_reference'] = $sourceUrl;
        $record['source_id'] = $sourceId;
        $record['review_status'] = 'pending';
        $record['is_active'] = 1;
        $table = 'tbl_kiny_vocabulary';
    } elseif ($kind === 'grammar') {
        if (empty($record['category']) || empty($record['title_en']) || empty($record['explanation_en'])) {
            throw new RuntimeException('Grammar records need category, title_en, and explanation_en.');
        }
        $record['source_id'] = $sourceId;
        $record['review_status'] = 'pending';
        $record['is_active'] = 1;
        $table = 'tbl_kiny_grammar';
    } elseif ($kind === 'verb_form') {
        if (empty($record['lemma']) || empty($record['tense']) || empty($record['form'])) {
            throw new RuntimeException('Verb-form records need lemma, tense, and form.');
        }
        $record['source_id'] = $sourceId;
        $record['review_status'] = 'pending';
        $record['is_active'] = 1;
        $table = 'tbl_kiny_verb_forms';
    } else {
        if (empty($record['kiny_text']) || empty($record['english_text'])) {
            throw new RuntimeException('Sentence records need kiny_text and english_text.');
        }
        $record['source_id'] = $sourceId;
        $record['review_status'] = 'pending';
        $record['is_active'] = 1;
        $table = 'tbl_kiny_sentence_examples';
    }

    if ($kind === 'sentence' && !in_array($record['example_type'] ?? 'sentence', ['sentence','phrase'], true)) {
        throw new RuntimeException('example_type must be sentence or phrase.');
    }
    if (isset($record['difficulty_level']) && !in_array($record['difficulty_level'], ['beginner','intermediate','advanced'], true)) {
        throw new RuntimeException('difficulty_level must be beginner, intermediate, or advanced.');
    }

    $insertFields = array_keys($record);
    if ($kind === 'vocabulary' || $kind === 'grammar') {
        $insertFields[] = 'created_by';
        $record['created_by'] = null;
    }
    $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $insertFields) . ') VALUES (' .
        implode(', ', array_fill(0, count($insertFields), '?')) . ')';
    $db->prepare($sql)->execute(array_values($record));
    $counts[$kind]++;
}
