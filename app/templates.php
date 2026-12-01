<?php
declare(strict_types=1);

/*
 * Templates for articles: a starting structure so internal write-ups have a consistent shape.
 * Built in: incident postmortem, runbook, how-to. Add or replace them in app/config.php:
 *
 *   'templates' => [
 *       'change' => ['name' => 'Change record', 'summary' => 'What changed and why.', 'body' => "## What changed\n\n..."],
 *       'howto'  => null,   // remove a built-in one
 *   ],
 */

const FIX_TEMPLATES = [
    'postmortem' => [
        'name' => 'Incident postmortem',
        'title' => 'Postmortem: <service> outage on <date>',
        'summary' => 'What happened, how long it lasted, who was affected, and the fix in one or two sentences.',
        'body' => <<<'MD'
## Summary

What happened, in two or three sentences.

## Impact

- **Duration:** start – end (time zone)
- **Who was affected:** users, services, regions
- **Severity:**

## Timeline

| Time | Event |
|---|---|
| 00:00 | First alert |
| 00:00 | Investigation started |
| 00:00 | Fix applied |
| 00:00 | Service back to normal |

## Root cause

What actually caused it, and why it wasn't caught earlier.

## Resolution

What was done to fix it, with the commands or changes:

```bash
# commands used
```

## What went well

-

## What didn't go well

-

## Action items

| Action | Owner | Due |
|---|---|---|
|  |  |  |
MD,
    ],
    'runbook' => [
        'name' => 'Runbook',
        'title' => 'Runbook: <task or alert name>',
        'summary' => 'What this runbook is for and when to use it.',
        'body' => <<<'MD'
## When to use this

The alert, symptom or request that calls for this runbook.

## Before you start

- Access or permissions needed
- Tools to have ready
- Who to tell before making changes

## Steps

1. First step:

   ```bash
   # command
   ```

2. Second step.

3. Third step.

## Check that it worked

How to confirm the system is healthy again:

```bash
# verification command
```

## Roll back

How to undo the steps if something goes wrong.

## Escalation

Who to contact if this doesn't fix it, and how.
MD,
    ],
    'howto' => [
        'name' => 'How-to guide',
        'title' => 'How to <do the thing> on <system>',
        'summary' => 'What the reader will be able to do after following this guide.',
        'body' => <<<'MD'
## Goal

What you'll have done by the end, and on which systems or versions this applies.

## Before you start

- Prerequisites
- Permissions

## Steps

1. Step one.

   ```bash
   # command
   ```

2. Step two.

## Check that it worked

How to tell it's done.

## Troubleshooting

| Problem | Fix |
|---|---|
|  |  |
MD,
    ],
];

/** Built-in templates merged with config 'templates' (a null value removes one). */
function fix_templates(): array
{
    $t = FIX_TEMPLATES;
    foreach ((array)config('templates', []) as $key => $tpl) {
        if ($tpl === null) {
            unset($t[$key]);
        } elseif (is_array($tpl) && !empty($tpl['name']) && isset($tpl['body'])) {
            $t[(string)$key] = ['name' => (string)$tpl['name'], 'title' => (string)($tpl['title'] ?? ''),
                'summary' => (string)($tpl['summary'] ?? ''), 'body' => (string)$tpl['body']];
        }
    }
    return $t;
}
