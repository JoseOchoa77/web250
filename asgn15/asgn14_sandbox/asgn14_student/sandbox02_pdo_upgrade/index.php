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

// The only operations this tool accepts. Keys are the form values;
// values are the labels shown in the drop-down menu.
const OPERATIONS = [
    'insert' => 'INSERT a new row',
    'select' => 'SELECT one row by ID',
];

// Wraps a validated name in MySQL backticks. This is safe only because
// validateNames() already allowed just letters, numbers, and underscores.
function quoteIdentifier(string $name): string
{
    return '`' . $name . '`';
}

// Builds a PDO snippet as plain TEXT from validated names.
// The returned code is only displayed; nothing here connects to MySQL or runs it.
function generateSnippet(string $tableName, string $fieldList, string $operation = 'insert'): string
{
    $tableName = trim($tableName);
    $fields = validateNames($tableName, trim($fieldList));

    // The operation comes from the form, so treat it like any other user input
    // and only accept a value from the allowed list.
    if (!array_key_exists($operation, OPERATIONS)) {
        throw new InvalidArgumentException('Choose INSERT or SELECT by ID from the operation list.');
    }

    // Both operations use the same validated table and fields;
    // only the code they build differs.
    if ($operation === 'select') {
        return buildSelectSnippet($tableName, $fields);
    }
    return buildInsertSnippet($tableName, $fields);
}

// INSERT: the fields are the columns to fill, each with its own :p_ placeholder.
function buildInsertSnippet(string $tableName, array $fields): string
{
    // Build the three matching lists in ONE loop. Using the same loop keeps the
    // columns, placeholders, and $values keys in the same order, so they always line up.
    $columns = [];
    $placeholders = [];
    $valueLines = [];
    foreach ($fields as $field) {
        $columns[] = quoteIdentifier($field);

        // Named placeholders stand in for VALUES. The p_ prefix marks them as
        // parameters so they are easy to tell apart from the column names.
        $placeholders[] = ':p_' . $field;

        // PDO matches $values keys to placeholders. The key leaves off the colon.
        $valueLines[] = "    'p_" . $field . "' => 'REPLACE_ME', // REPLACE_ME: example value for `" . $field . "`";
    }

    // Assemble the snippet one line at a time, then join the lines with newlines.
    // Single-quoted PHP strings keep $sql, $values, $stmt, and $pdo as literal text.
    $lines = [];
    $lines[] = '// Insert one row into ' . quoteIdentifier($tableName) . ' with a PDO prepared statement.';
    $lines[] = '// Assumes an existing PDO connection in $pdo.';
    $lines[] = '$sql = "INSERT INTO ' . quoteIdentifier($tableName) . ' (' . implode(', ', $columns) . ')';
    $lines[] = '        VALUES (' . implode(', ', $placeholders) . ')";';
    $lines[] = '';
    $lines[] = '// Replace every REPLACE_ME example value before running this code.';
    $lines[] = '$values = [';
    foreach ($valueLines as $valueLine) {
        $lines[] = $valueLine;
    }
    $lines[] = '];';
    $lines[] = '';
    $lines[] = '// prepare() sends the SQL with placeholders; execute() sends the values separately.';
    $lines[] = '$stmt = $pdo->prepare($sql);';
    $lines[] = '$stmt->execute($values);';

    return implode("\n", $lines);
}

// SELECT by ID: the fields are the columns to RETRIEVE. The row is found by
// its `id` primary key, so there is a single :lookup_id placeholder.
// `id` may also appear in the field list if the user wants it returned.
function buildSelectSnippet(string $tableName, array $fields): string
{
    $columns = [];
    foreach ($fields as $field) {
        $columns[] = quoteIdentifier($field);
    }

    $lines = [];
    $lines[] = '// Select one row from ' . quoteIdentifier($tableName) . ' by its id with a PDO prepared statement.';
    $lines[] = '// Assumes an existing PDO connection in $pdo and a unique primary key column named `id`.';
    $lines[] = '$sql = "SELECT ' . implode(', ', $columns) . ' FROM ' . quoteIdentifier($tableName);
    $lines[] = '        WHERE `id` = :lookup_id";';
    $lines[] = '';
    $lines[] = '// REPLACE_ME: 1 is only an example ID. Use the id of the row you want.';
    $lines[] = "\$values = ['lookup_id' => 1];";
    $lines[] = '';
    $lines[] = '// prepare() sends the SQL with its placeholder; execute() sends the ID separately.';
    $lines[] = '$stmt = $pdo->prepare($sql);';
    $lines[] = '$stmt->execute($values);';
    $lines[] = '';
    $lines[] = '// fetch() returns the row as an associative array, or false if no row has that id.';
    $lines[] = '$row = $stmt->fetch(PDO::FETCH_ASSOC);';

    return implode("\n", $lines);
}

$tableName = 'birds';
$fieldList = 'common_name, scientific_name';
$operation = 'insert';
$snippet = '';
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $tableName = readPostText('table_name', $errors);
    $fieldList = readPostText('fields', $errors);
    $operation = readPostText('operation', $errors);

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
    <title>PDO Generator</title>
</head>
<body>
<main>
    <p>WEB 250 · SANDBOX 2</p>
    <h1>Build your PDO sidekick</h1>
    <p>Give the repetitive typing to your toolbox. Choose an operation, enter a table and its fields, then generate a PHP/PDO snippet.</p>
    <p>This tool displays code as text. It does not connect to MySQL or change any records. Generated snippets need your existing <code>$pdo</code> connection and matching table fields before use.</p>
    <p><strong>Status:</strong> The generator builds INSERT snippets and SELECT-by-ID snippets. SELECT assumes the table has a unique primary key column named <code>id</code>.</p>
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
            <label for="operation">Operation</label><br>
            <select id="operation" name="operation" aria-describedby="operation-help">
                <?php foreach (OPERATIONS as $value => $label): ?>
                    <?php // Re-select the submitted choice so the form keeps the user's value. ?>
                    <option value="<?= h($value) ?>"<?= $value === $operation ? ' selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select><br>
            <small id="operation-help">INSERT fills the listed fields. SELECT by ID retrieves the listed fields from the row whose <code>id</code> matches.</small>
        </p>

        <p>
            <label for="table-name">Table name</label><br>
            <input id="table-name" name="table_name" size="32" value="<?= h($tableName) ?>" maxlength="64" required aria-describedby="name-help"><br>
            <small id="name-help">Use letters, numbers, and underscores; start with a letter or underscore. Maximum 64 characters per name.</small>
        </p>

        <p>
            <label for="fields">Field names, separated by commas</label><br>
            <input id="fields" name="fields" size="60" value="<?= h($fieldList) ?>" maxlength="512" required aria-describedby="field-help"><br>
            <small id="field-help">Try common_name, scientific_name. For SELECT, these are the columns to retrieve, and you may include id. Maximum 12 fields and 512 characters total.</small>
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

    <?php // The button starts hidden so it only appears when JavaScript can run it.
          // The read-only textarea above can always be selected and copied by hand. ?>
    <p>
        <button type="button" id="copy-button" hidden>Copy code</button>
        <span id="copy-status" role="status" aria-live="polite"></span>
    </p>

    <p><small>Paste the snippet inside an existing PHP block. Replace its example values before using it.</small></p>
    <p>Make it yours: give your tool a name, make one repetitive task easier, and, if you like, add your own CSS.</p>
</main>

<script>
// Copy button: progressive enhancement. Without JavaScript, the page still works
// and the snippet can be selected by hand.
const output = document.getElementById('generated-code');
const copyButton = document.getElementById('copy-button');
const copyStatus = document.getElementById('copy-status');

// JavaScript is running, so it is now safe to show the button.
copyButton.hidden = false;

copyButton.addEventListener('click', async function () {
    // Clear the old message so a new one is announced each time.
    copyStatus.textContent = '';

    if (output.value === '') {
        copyStatus.textContent = 'Generate code first, then copy it.';
        return;
    }

    try {
        // The Clipboard API only exists on secure pages (https or localhost).
        if (!navigator.clipboard) {
            throw new Error('Clipboard API unavailable');
        }
        // writeText() returns a promise; await waits until copying really succeeds.
        await navigator.clipboard.writeText(output.value);
        copyStatus.textContent = 'Copied the code to your clipboard.';
    } catch (error) {
        // The browser blocked or lacks clipboard access: select the code instead
        // so the user can copy it with one keyboard shortcut.
        output.focus();
        output.select();
        copyStatus.textContent = 'Press Ctrl+C or Command+C to copy.';
    }
});
</script>
</body>
</html>
