<?php
declare(strict_types=1);

// This application builds PHP code as TEXT. It never connects to a database.
// Escape anything displayed in HTML, including the generated code itself.
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// A form normally sends strings. This also handles a malformed array input kindly.
function readPostText(string $key, array &$errors): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        $errors[] = 'Please enter ordinary text in each form field.';
        return '';
    }
    return trim($value);
}

// Placeholders represent VALUES, not table or column names. Restrict names first.
// These classroom rules deliberately support simple MySQL identifiers only.
function validateNames(string $tableName, string $fieldList): array
{
    $pattern = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D';
    if (preg_match($pattern, $tableName) !== 1) {
        throw new InvalidArgumentException('Table name: use 1–64 letters, numbers, or underscores, starting with a letter or underscore.');
    }
    if ($fieldList === '') {
        throw new InvalidArgumentException('Enter at least one field name. Try common_name, scientific_name.');
    }
    if (strlen($fieldList) > 512) {
        throw new InvalidArgumentException('Keep the complete field list to 512 characters or fewer.');
    }

    $fields = array_map('trim', explode(',', $fieldList));
    if (count($fields) > 12) {
        throw new InvalidArgumentException('Keep this small tool to 12 fields or fewer.');
    }

    $seen = [];
    foreach ($fields as $field) {
        // Do not silently discard empty items: a double comma may be a mistake.
        if ($field === '') {
            throw new InvalidArgumentException('A field name is missing. Remove extra commas or fill in the missing name.');
        }
        if (preg_match($pattern, $field) !== 1) {
            throw new InvalidArgumentException('Each field needs 1–64 letters, numbers, or underscores, starting with a letter or underscore.');
        }
        $comparisonName = strtolower($field);
        if (in_array($comparisonName, $seen, true)) {
            throw new InvalidArgumentException('Each field should appear only once. Check for repeated names.');
        }
        $seen[] = $comparisonName;
    }
    return $fields;
}

// A pure generator is easier to inspect: the same input produces the same text.
function generateSnippet(string $tableName, string $fieldList, string $operation = 'insert'): string
{
    $tableName = trim($tableName);
    $fields = validateNames($tableName, trim($fieldList));
    if (!in_array($operation, ['insert'], true)) {
        throw new InvalidArgumentException('Choose one of the operations shown in the menu.');
    }

    $columns = [];
    $placeholders = [];
    $valueLines = [];
    foreach ($fields as $field) {
        // The validation above makes these safe to place inside MySQL backticks.
        $columns[] = '`' . $field . '`';
        $key = 'p_' . $field;
        $placeholders[] = ':' . $key;
        $valueLines[] = "    '" . $key . "' => 'REPLACE_ME',";
    }

    $sql = 'INSERT INTO `' . $tableName . '` (' . implode(', ', $columns)
        . ') VALUES (' . implode(', ', $placeholders) . ')';

    $snippet = "// Paste inside an existing PHP block in your application.\n"
        . "// Requires a connected PDO object named \$pdo and matching MySQL fields.\n";
    $snippet .= "// Replace REPLACE_ME with the appropriate validated values.\n";
    $snippet .= "\$values = [\n" . implode("\n", $valueLines) . "\n];\n\n"
        . "\$sql = \"" . $sql . "\";\n"
        . "\$stmt = \$pdo->prepare(\$sql);\n"
        . "\$stmt->execute(\$values);\n";
    return $snippet;
}

$tableName = 'birds';
$fieldList = 'common_name, scientific_name';
$operation = 'insert';
$snippet = '';
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tableName = readPostText('table_name', $errors);
    $fieldList = readPostText('fields', $errors);

    if ($errors === []) {
        try {
            $snippet = generateSnippet($tableName, $fieldList, $operation);
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
    // An invalid request leaves $snippet empty so yesterday's output cannot linger.
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PDO INSERT Generator</title>
</head>
<body>
<main>
    <p>WEB 250 · SANDBOX 1 SOLUTION</p>
    <h1>The tiny PDO generator</h1>
    <p>Give the repetitive typing to your toolbox. Enter a table and its fields, then generate a PHP/PDO snippet.</p>
    <p>This tool displays code as text. It does not connect to MySQL or change any records. Generated snippets need your existing <code>$pdo</code> connection and matching table fields before use.</p>

    <?php if ($errors !== []): ?>
        <div role="alert">
            <strong>One small fix:</strong>
            <ul>
                <?php foreach (array_unique($errors) as $error): ?>
                    <li><?= h($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="index.php">
        <p>
            <label for="table-name">Table name</label><br>
            <input id="table-name" name="table_name" size="32" value="<?= h($tableName) ?>" maxlength="64" required aria-describedby="name-help"><br>
            <small id="name-help">Use letters, numbers, and underscores; start with a letter or underscore. Maximum 64 characters per name.</small>
        </p>

        <p>
            <label for="fields">Field names, separated by commas</label><br>
            <input id="fields" name="fields" size="60" value="<?= h($fieldList) ?>" maxlength="512" required aria-describedby="field-help"><br>
            <small id="field-help">Try common_name, scientific_name. Maximum 12 fields and 512 characters total.</small>
        </p>

        <div>
            <button type="submit">Generate code</button>
            <a href="index.php">Reset example</a>
        </div>
    </form>

    <h2>Your snippet</h2>
    <p>
        <label for="generated-code">Generated PHP code</label><br>
        <textarea id="generated-code" rows="15" cols="90" readonly spellcheck="false" placeholder="Your generated code will appear here."><?= h($snippet) ?></textarea>
    </p>

    <p><small>Paste the snippet inside an existing PHP block. Replace its example values before using it.</small></p>
    <p>Make it yours: give your tool a name, make one repetitive task easier, and, if you like, add your own CSS.</p>
</main>

</body>
</html>
