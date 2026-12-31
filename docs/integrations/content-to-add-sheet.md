# Content to Add sheet

When someone uses the Contact Us form to tell us about "A new show/actor/character", or uses **Suggest an Edit** on a show, character or actor page, the site checks what they wrote and adds it to the **LWTV: Content to Add** Google Sheet for a human to review. Nobody has to retype it.

Code: `plugins/lwtv-plugin/php/plugins/gravity-forms/` (`Submission_Triage` queues, `Triage_Runner` does the work, `Edit_Context` and `Edit_Form_Fields` handle edit suggestions, `Gemini_Client`, `Sheets_Client` and `Lwtv_Lookup` talk to the outside), `plugins/lwtv-plugin/php/schedulers/class-sheet-triage-task.php`, and `plugins/lwtv-plugin/php/wp-cli/cli-triage.php` (`wp lwtv triage`).

## What happens

1. The form is submitted. Nothing slow runs during the request. The entry ID is queued on Action Scheduler (group `lwtv`).
2. Gemini reads the show title and the description text and picks out the characters. It is never sent the submitter's name or email. It only fills a controlled field (sexuality, gender, queerness, cliches) when the text says so outright and the value is on the sheet's `Lists` tab. A character is kept only if the text names them, and an actor only if the text names the actor. Anything else stays blank.
3. Each character is checked in this order, and the first hit wins:
   - Already on LWTV (a show with that title and a linked character with that name, drafts included): skipped.
   - Already on the **To Add** tab: the new text is appended to that row.
   - On **Completed** or **Questionable**: skipped.
   - In the old `To Add (NEW)` or `To Add (existing)` lists: skipped.
   - Otherwise: a new row on **To Add**.
4. Rows are written: first the appends to existing To Add rows, then any new rows, each added just past the last row of the tab (a blank row in the middle of the tab is left alone).
5. The entry gets a note from LWTV Robot saying what happened to each character.

Rows the robot writes or changes get Status `Needs Verification`. New rows also get **Already Exists**: `Yes` when the show is live on LWTV (published, by title or alternate title, the same match the duplicate check uses), `No` otherwise. When the robot appends to an existing row, it fills Already Exists only if that cell is blank. When it appends to an existing row, the description gets a line like `— Added 2026-11-09 from form entry #4521 —` followed by the new text, and the entry ID is added to `Form Entry`. It never changes any other filled-in cell. If two To Add rows could match, it edits neither and writes a new row, and the note lists the row numbers.

A fallback row (Status `Needs Verification`, the show, the raw text and the entry ID, nothing else) is written instead, so a submission is not lost, when:

- the show title is blank, or the description is blank;
- Gemini returns no usable characters (nobody found, or nobody the text actually names);
- Gemini fails with a permanent error (for example HTTP 400), or fails with a temporary error on the final attempt. Temporary errors are retried first. The entry note includes the short error message. If Gemini answers but names no one the text mentions, the note says "No characters named in the text" instead.

## Edit suggestions

Show, character and actor pages all use the same **Suggest an Edit** form (Gravity Forms form 1): Name (1), Email (2), the suggestion (4), hidden Post Title (7) and URL (8). Its entries go through the same queue, spam and moderation holds, and release button as Contact Us entries. They skip the submit-time duplicate check, because they are always about something already on the site.

The form also gets a hidden **Post ID** field (ID 100, admin label `lwtv_post_id`, default value `{embed_post:ID}`). It is added in code by `Edit_Form_Fields` when the form renders, validates and submits, and on the entry screens. It is not stored in the Gravity Forms form, and nothing needs changing there. If the form ever gets a real field 100, the code leaves it alone. Entries without a Post ID (older ones, or a page that did not fill it) fall back to the URL field, then the entry's source URL.

Each edit suggestion gets one new row on **To Add**:

| Column | Show page | Character page | Actor page |
| --- | --- | --- | --- |
| Name | | the character | |
| Actor | | the actors LWTV links to the character | the actor |
| Show | the show | the shows LWTV links to the character | |
| Description | see below | see below | see below |
| Form Entry | entry ID | entry ID | entry ID |
| Already Exists | `Yes` | `Yes` | `Yes` |

Queerness, Cliches, Sexuality, Gender and Image stay blank. The suggestion never fills them.

Description holds a link to the post (with its ID), then Gemini's review, then who sent it, then the text as submitted:

```text
Suggested edit for character "Bianca Grieve" (post 12058): https://lezwatchtv.com/character/bianca-grieve/
Summary: The visitor wants 2014 added to Bianca's Janet King appearance.
Proposed changes:
- Show Appearances: Janet King (regular; 2017, 2016) → Janet King (regular; 2017, 2016, 2014)
Suggested by: Testy McTest
— Submitted text —
...
```

Gemini is shown the page's current values (title, air dates, stations, genres, tropes and so on for shows; shows, actors, gender, sexuality, romantic, cliches and death dates for characters; dates, links, gender, sexuality, romantic, pronouns and characters for actors) and the submitted text. It is never sent the submitter's name or email, an actor's other names (they can be dead names), or a date of birth or social links the actor has marked private. It proposes which field changes and to what. The code then checks every proposal (`Build\Edit_Diff`):

- The current value in the row always comes from LWTV, not from Gemini.
- A change to a field that wasn't offered is listed as **Other**.
- Sexuality, gender, romantic orientation, pronouns and actors are never inferred. A proposal for one of them is kept only when the submitted text names the suggested value itself ("lesbian" in the text does not make "Homosexual"). The row says how many were left out.
- If Gemini thinks the text is spam, the row still goes on the sheet, with a `Possible spam (AI): ...` line, so a human decides.

If Gemini fails (after the usual retries) or the text is blank, the row is written anyway, with `AI review unavailable (...)` and the raw text. Re-running an entry never writes a second row: the Form Entry column records it.

## Setup

You will need to add these to `wp-config.php`:

| Constant | What it is |
| --- | --- |
| `LWTV_GEMINI_EMAIL` | Email address (not used by code, but saved for later) |
| `LWTV_GEMINI_API_KEY` | Gemini API key. |
| `LWTV_GOOGLE_SERVICE_ACCOUNT` | Absolute path to the service account's JSON key file. |
| `LWTV_CONTENT_SHEET_ID` | ID of the spreadsheet to write to. There is no default: production sets the real sheet's ID, and staging or local sites set a copy's. |

If any required constant is missing (or the key file can't be read), the feature does nothing and logs it once. It never breaks the form.

Most of these are created in [Google Cloud](https://console.cloud.google.com)

### Update `wp-config`

In your config, look for the define `WP_ACCESSIBLE_HOSTS` and add `oauth2.googleapis.com,sheets.googleapis.com,generativelanguage.googleapis.com` to it.

eg:

```bash
define( 'WP_ACCESSIBLE_HOSTS', 'api.wordpress.org,*.wordpress.org,api.tvmaze.com,wikidata.org,*.wikidata.org,api.themoviedb.org,image.tmdb.org,*.wikipedia.org,*.tvmaze.com,oauth2.googleapis.com,sheets.googleapis.com,generativelanguage.googleapis.com' );
```

Then add these:

```bash
// Google AI
define( 'LWTV_GEMINI_MODEL', 'gemini-3.8-flash' );
define( 'LWTV_GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta/models/' );
```

### Create Project

If you have not yet, create a project. We use the LezWatchTV project.

### Enable Google Sheets API

Go to **API & Services** > **Library**

Look for **Google Sheets API** and add it.

### Create Google Service Account

Go to **IAM & Admin** > **Service Accounts**

Create a new account

- Name: LWTV Automation
- Description: Automated service account to process content

Once created, click on the **Keys** tab and create a json key. Save it to 1Password and then you will need to add the file _outside_ webroot (i.e. `/home/user/folder/google-lwtv-sheet-automation.json`)

### Add to Google Sheet

Open the sheet, share it with the service account's email address as **Editor**.

On the **To Add** tab, add a header `Form Entry` in column K and a header `Already Exists` in column L (the code finds columns by header text, and stops with an error if a required header is missing). `Already Exists` is optional: without it the robot leaves that value out and says so in the entry note.

Test against a copy of the sheet first, by pointing `LWTV_CONTENT_SHEET_ID` at the copy.

To get the ID, you want to take part of the URL between `/d/` and `/edit/`:

```shell
https://docs.google.com/spreadsheets/d/1Vzszix3_hAbTG7gKwYg_tqfe2LJ6LVKYY6OcNhQ9MhY/edit?usp=sharing
                                       └──────────────── sheet ID ────────────────┘
```

### Create Gemini API Key

The Gemini key comes from [Google AI Studio](https://aistudio.google.com) (Get API key → Create API key). It shows the projects you have, so pick the one where you made the service account. Paste the key into LWTV_GEMINI_API_KEY.

This key is saved in 1Password.

## Duplicate submissions

Before Gravity Forms sends the notification email, `Duplicate_Check` reads the sheet and asks Gemini which characters the submission names. This happens while the submitter waits. Every named character has to match:

| Every named character is… | Email | Submitter sees | Entry | Sheet |
| --- | --- | --- | --- | --- |
| linked to a **published** show (title or alternate title), or on the Completed tab | skipped | "Already Added" | kept, marked read, note added | not queued |
| on LWTV or waiting on To Add / a legacy tab, with at least one on the sheet | skipped | "Already to-do" | kept, marked read, note added | not queued |
| anything else, including one new character | sent | default confirmation | as normal | queued as normal |

Questionable rows don't count as duplicates. Spam and moderated entries, and any error or timeout, get the normal behaviour. Gemini's answer is saved on the entry (meta `lwtv_sheet_triage_gemini`), so the background job doesn't ask again. The confirmation copy lives in `Duplicate_Check::message()` and can be changed with the `lwtv_duplicate_check_message` filter. The live show list is cached for an hour, so a show published in the last hour isn't matched yet.

### Speed and timeouts

The submitter waits for one sheet read and one Gemini call. Each Google call gets its own limit: `Duplicate_Check::SUBMIT_TIMEOUT` (20 seconds), changeable with the `lwtv_duplicate_check_timeout` filter. It was 12 seconds until 8.4.0, when Gemini took 11.5–12.7 seconds in testing and timed out at 12. The limit is per call, not for the whole check. The sheet read can be two calls (a token request, which is cached for most of an hour, then the read), so the worst case is about three times the limit.

Gemini is skipped when the show is neither live on LWTV nor in the Show column of To Add, Completed or a legacy tab. No character can match then, so the verdict is the same without it. The background job asks Gemini later, as it would after a timeout.

When the sheet read or Gemini times out or fails, the entry gets a warning note starting "Duplicate check:" that names what timed out and says the submission may be a duplicate. Look for it when reviewing the sheet: those entries were queued as normal.

### Measuring latency

Every checked entry gets a timing record in the entry meta `lwtv_duplicate_check_timing`, as JSON:

```json
{"outcome":"answered","sheet_ms":412,"gemini_ms":7013,"timeout":20}
```

| `outcome` | Meaning |
| --- | --- |
| `answered` | Gemini answered in time (the verdict may still be "not a duplicate") |
| `skipped_unknown_show` | the show isn't on LWTV or the sheet, so Gemini wasn't asked (`gemini_ms` is null) |
| `gemini_timeout` / `gemini_error` | Gemini ran out of time, or failed another way; handled as normal |
| `sheet_timeout` / `sheet_error` | the sheet read ran out of time, or failed; Gemini wasn't asked |

Entries that weren't checked (another topic, spam, moderated, empty show or description) have no record. To see how often the check times out and how slow Gemini is, run this against the site's database (`wp db query`, or any MySQL client; change `wp_` if the table prefix is different):

```sql
SELECT JSON_UNQUOTE( JSON_EXTRACT( meta_value, '$.outcome' ) ) AS outcome,
	COUNT(*) AS entries,
	ROUND( AVG( JSON_EXTRACT( meta_value, '$.gemini_ms' ) ) ) AS avg_gemini_ms,
	MAX( JSON_EXTRACT( meta_value, '$.gemini_ms' ) ) AS max_gemini_ms,
	ROUND( AVG( JSON_EXTRACT( meta_value, '$.sheet_ms' ) ) ) AS avg_sheet_ms
FROM wp_gf_entry_meta
WHERE meta_key = 'lwtv_duplicate_check_timing'
GROUP BY outcome;
```

To list the answered times, slowest first, and judge a limit against them:

```sql
SELECT entry_id, JSON_EXTRACT( meta_value, '$.gemini_ms' ) AS gemini_ms
FROM wp_gf_entry_meta
WHERE meta_key = 'lwtv_duplicate_check_timing'
	AND JSON_UNQUOTE( JSON_EXTRACT( meta_value, '$.outcome' ) ) = 'answered'
ORDER BY gemini_ms DESC;
```

A timed-out call stops at the limit, so `gemini_ms` for `gemini_timeout` rows is about the limit, not how long Gemini would have taken. Entries from before this record was added only have `lwtv_sheet_triage_gemini` (an answer, no timing) and, if they failed, a debug-log line.

## Held entries

Spam entries and entries flagged for moderation are not sent to the sheet. They are held, and the entry gets a note saying so.

- **Spam** is released when you un-spam the entry.
- **Moderation** is released when the entry is approved by an approval feed.
- Either one can be released by hand: on the entry screen, open the **Content to Add sheet** box and press **Release to Content sheet**. This is the normal way to do it.

An entry is only released once it has been queued. If it can't be queued (the feature isn't configured, Action Scheduler is unavailable, or the entry is already on the sheet), it stays held and the note says why.

If you can't use the button, `wp lwtv triage <entry_id> --force` does the same thing from the command line.

## Command line

```bash
wp lwtv triage 4521              # queue it
wp lwtv triage 4521 --now        # run it right now and print what happened
wp lwtv triage 4521 --force      # clear the held and done markers first
wp lwtv triage 4521 --force --now
```

Without `--force` the command refuses an entry that is held or already done. It also refuses entries that are neither about a new show, actor or character nor an edit suggestion.

`--now` runs as the final attempt. A Gemini failure there is not shown as an error: the fallback row with the raw text is written to the real sheet, and the entry is marked done. Only Sheets, configuration and missing-header errors (and "another run for this entry is in progress") come back as errors.

Re-running with `--force` does not duplicate rows this entry already wrote, because the `Form Entry` column records which entries have been written. One exception: if the first run wrote a fallback row and Gemini now succeeds, the named character rows are added beside the fallback row, which stays.

## When something goes wrong

- **The entry's notes.** Every outcome, and every failure, is written there. The **Content to Add sheet** box on the entry screen says whether it is done, held, queued or not queued.
- **Debug log.** `wp lwtv debug-log tail`, topic `submissions`.
- **Action Scheduler.** Tools, Scheduled Actions, group `lwtv`, hook `lwtv_sheet_triage_task`. Temporary Google or Gemini errors are retried with a growing delay, up to five attempts in all (the first run included). On the last attempt a Gemini error falls back to the raw-text row; a Google Sheets error leaves an error note on the entry. Only one run per entry happens at a time; a second one is retried later. Run `wp lwtv triage <id> --now` to see the error directly.
