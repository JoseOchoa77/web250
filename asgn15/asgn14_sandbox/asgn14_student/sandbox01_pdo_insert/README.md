# Sandbox 1 starter

Open this folder's `index.php` through your PHP server. The form, input checks, and output area already work. Clicking **Generate code** returns a checkpoint message because `generateSnippet()` contains the deliberate TODO.

Follow the Sandbox 1 section of [asgn14_assignment.md](../asgn14_assignment.md) for the AI prompt and step-by-step exercise.

Your task is to have AI finish the generator, then test the resulting code. You are generating a PHP/MySQL snippet as text. You do not need a database, Composer, an API key, or an AI connection in this app.

## What belongs in the output

For table `birds` and fields `common_name, scientific_name`, use MySQL backticks around the identifiers, placeholders `:p_common_name` and `:p_scientific_name`, and matching `$values` keys without colons. Each demonstration value is the string `REPLACE_ME`.

The generated snippet uses the application's existing `$pdo` connection. It is not a complete stand-alone program. Keep it as text in this generator.

The supplied page uses plain HTML with no CSS. You may write your own CSS to personalize your final tool; styling is optional and ungraded.
