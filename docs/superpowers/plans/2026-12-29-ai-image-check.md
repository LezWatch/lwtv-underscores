# AI Image Check Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** When an image is uploaded, read its metadata for signs of AI generation and ask the editor "Is this AI-generated?". The answer is recorded with who gave it, and a tools tab (surfaced in Data Health) lists AI-flagged images and the ones where an editor said no despite the evidence.

**Architecture:** Detection is a pure `build/` transform over the file's bytes and its EXIF Software string. A small WordPress glue class runs it on `add_attachment`, adds the question to the attachment details next to Attribution, and saves the answer. A new debugger check (collector → pure rules → `Scan::finish`) becomes a `TOOL_TABS` report tab, which Data Health picks up through its existing tiers.

**Tech Stack:** PHP 8.1+, WordPress 6.5+, PHPUnit (pure tests, no WP bootstrap), PHPStan, phpcs (WordPress-Extra).

**Spec:** `docs/superpowers/specs/2026-12-29-ai-image-check-design.md`

## Global Constraints

- Work on a branch cut from `origin/release/8.3.2`. The PR goes into `release/8.3.2`. There is no milestone.
- **No commits.** The user reviews and commits the whole change as one diff at the end. Every task ends with "stop, don't commit". This overrides the skill's commit steps.
- Nothing is sent off-site. Detection reads only the uploaded file. No Gemini, no HTTP.
- Only new uploads are checked. There's no backfill or scan of existing media.
- There's no front-end output of any kind.
- Text domain `lwtv-underscores` for every user-facing string.
- New meta keys go into `Meta_Registry::DOCUMENTED`, or `MetaRegistryTest` fails CI: `lwtv_ai_signals`, `lwtv_ai_answer`, `lwtv_ai_answered_by`, `lwtv_ai_answered_at`.
- Answers are exactly `yes`, `no` or `unsure`.
- A C2PA manifest on its own is **not** a signal.
- Generator names are matched **only** in EXIF `Software` and XMP `CreatorTool`, never in captions or the rest of the file. "Firefly" is also a TV show.
- Run `nvm use` before any npm command. Run PHPStan as `TMPDIR=<scratchpad>/phpstan-tmp composer analyse`, because parallel sessions share the default temp directory.

## Calls made in this plan (for the user to check)

- **Data Health tier `backlog`**, not `attention`. Confirmed AI images stay listed permanently as the record, so `attention` would never clear.
- **One table, not two sections.** The report renderer draws one table, so the Problem column says "Flagged as AI" or "Editor said not AI". Disputed images use the second wording only.
- **No thumbnail column.** The shared `Validation::table_content()` draws title, edit and view links. Adding a thumbnail would mean forking the renderer for one tab.
- **The file is read up to 4 MB** (`Ai_Signals::READ_LIMIT`). A signal past that point is missed.
- **"Who" is only recorded when the answer changes.** Re-saving alt text later doesn't make someone else the answerer.

## Review Focus

1. **A press still whose caption mentions "Firefly"** (the show) or "Midjourney" must produce no signal. Pinned in Task 1 by `test_generator_names_outside_software_fields_are_ignored`.
2. **A camera-signed photo with a C2PA manifest but no AI source type** must produce no signal. Pinned in Task 1 by `test_c2pa_manifest_alone_is_not_a_signal`.
3. **A truncated or corrupt PNG** must return no PNG signals, without warnings or an endless loop. Pinned in Task 1 by `test_truncated_png_is_safe`.
4. **A second editor re-saving the attachment** without changing the answer must not replace who answered. Pinned in Task 2 by `test_unchanged_answer_is_not_recorded`.
5. **A large image (over 2560px) that WordPress scales** must still be checked against the original's metadata. Not unit-testable, so it's verified live in Task 3, Step 6.

---

### Task 0: Branch setup

- [ ] **Step 1:** Create a worktree on a new branch `feat/ai-image-check` from `origin/release/8.3.2`.
- [ ] **Step 2:** Copy the spec and this plan from the planning worktree (`.claude/worktrees/review-plans-docs-9c78a6/docs/superpowers/{specs,plans}/2026-12-29-ai-image-check*`) into the same paths in the new worktree.
- [ ] **Step 3:** Run `composer install`, then `composer install` again in `plugins/lwtv-plugin`. Then run `vendor/bin/phpunit`. Expected: green, which is the baseline.

---

### Task 1: Pure detection — `Ai_Signals`

**Files:**
- Create: `plugins/lwtv-plugin/php/media/build/class-ai-signals.php`
- Create: `tests/unit/Media/AiSignalsTest.php`
- Modify: `tests/bootstrap.php`. Add a `require_once` for the new class next to the other `build/` requires.

**Interfaces:**
- Produces:
  - `namespace LWTV\Media\Build; class Ai_Signals`
  - `const READ_LIMIT = 4194304;`
  - `const SOURCE_TYPES = array( 'trainedAlgorithmicMedia', 'compositeWithTrainedAlgorithmicMedia' );`
  - `const GENERATORS = array( 'Midjourney', 'DALL-E', 'DALL·E', 'OpenAI', 'ChatGPT', 'Adobe Firefly', 'Stable Diffusion', 'ComfyUI', 'Automatic1111', 'InvokeAI', 'Imagen', 'Gemini', 'Ideogram', 'Leonardo', 'FLUX', 'NovelAI', 'Krea', 'Runway' );`
  - `const PNG_KEYWORDS = array( 'parameters', 'prompt', 'workflow', 'sd-metadata', 'invokeai_metadata', 'Dream' );`
  - `public static function detect( string $bytes, string $exif_software = '' ): array`. Returns `list<array{type: 'source_type'|'generator'|'png_text', value: string}>`, de-duplicated, in the order found.
  - `public static function summary( array $signals ): string`. Returns one line of human text, like `AI source type: trainedAlgorithmicMedia · Generator: Midjourney · PNG text: parameters`. Returns `''` for none.

- [ ] **Step 1: Write the failing tests** in `tests/unit/Media/AiSignalsTest.php`. Add a private helper `png( array $chunks ): string` that builds a PNG signature and length/type/data/`crc32` chunks, with IHDR first and IEND last.

```php
public function test_iptc_source_type_in_xmp_is_found(): void {
	$xmp = '<x:xmpmeta><rdf:Description Iptc4xmpExt:DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia"/></x:xmpmeta>';
	$this->assertSame( array( array( 'type' => 'source_type', 'value' => 'trainedAlgorithmicMedia' ) ), Ai_Signals::detect( "\xFF\xD8junk" . $xmp . 'junk' ) );
}
public function test_composite_source_type_inside_c2pa_is_found(): void {
	// C2PA manifests embed the same IPTC URI as a plain CBOR text string.
	$this->assertSame( 'compositeWithTrainedAlgorithmicMedia', Ai_Signals::detect( "jumbc2pa\x00\x01digitalSourceType\x78\x40http://cv.iptc.org/newscodes/digitalsourcetype/compositeWithTrainedAlgorithmicMedia" )[0]['value'] );
}
public function test_c2pa_manifest_alone_is_not_a_signal(): void {
	$this->assertSame( array(), Ai_Signals::detect( "jumbc2pa\x00c2pa.signature\x00digitalsourcetype/digitalCapture" ) );
}
public function test_exif_software_generator_is_found_case_insensitively(): void {
	$this->assertSame( array( array( 'type' => 'generator', 'value' => 'Midjourney' ) ), Ai_Signals::detect( '', 'midjourney v7' ) );
}
public function test_xmp_creator_tool_generator_is_found_in_both_forms(): void {
	$this->assertSame( 'Adobe Firefly', Ai_Signals::detect( '<rdf:Description xmp:CreatorTool="Adobe Firefly 3"/>' )[0]['value'] );
	$this->assertSame( 'ComfyUI', Ai_Signals::detect( '<xmp:CreatorTool>ComfyUI</xmp:CreatorTool>' )[0]['value'] );
}
public function test_generator_names_outside_software_fields_are_ignored(): void {
	$this->assertSame( array(), Ai_Signals::detect( '<dc:description>Firefly cast photo, styled like Midjourney</dc:description>', 'Adobe Photoshop 26.1' ) );
}
public function test_png_text_keywords_are_found(): void {
	$bytes = $this->png( array( array( 'tEXt', "parameters\0a cat, Steps: 20" ), array( 'iTXt', "workflow\0\0\0\0\0{}" ), array( 'tEXt', "Comment\0hello" ) ) );
	$this->assertSame( array( array( 'type' => 'png_text', 'value' => 'parameters' ), array( 'type' => 'png_text', 'value' => 'workflow' ) ), Ai_Signals::detect( $bytes ) );
}
public function test_truncated_png_is_safe(): void {
	$bytes = substr( $this->png( array( array( 'tEXt', "parameters\0x" ) ) ), 0, 30 );
	$this->assertSame( array(), Ai_Signals::detect( $bytes ) );
	$this->assertSame( array(), Ai_Signals::detect( "\x89PNG\r\n\x1a\n\xFF\xFF\xFF\xFFtEXt" ) ); // Declared length far past the end.
}
public function test_duplicates_are_collapsed(): void {
	$uri = 'digitalsourcetype/trainedAlgorithmicMedia';
	$this->assertCount( 1, Ai_Signals::detect( $uri . ' ' . $uri ) );
}
public function test_plain_photo_has_no_signals(): void {
	$this->assertSame( array(), Ai_Signals::detect( "\xFF\xD8\xFF\xE1Exif\0\0", 'Canon EOS R5' ) );
}
public function test_summary_reads_as_one_line(): void {
	$this->assertSame( 'AI source type: trainedAlgorithmicMedia · Generator: Midjourney', Ai_Signals::summary( array( array( 'type' => 'source_type', 'value' => 'trainedAlgorithmicMedia' ), array( 'type' => 'generator', 'value' => 'Midjourney' ) ) ) );
	$this->assertSame( '', Ai_Signals::summary( array() ) );
}
```

- [ ] **Step 2:** Run `vendor/bin/phpunit --filter AiSignals`. Expected: FAIL, class not found.

- [ ] **Step 3: Implement `Ai_Signals`.**
  - **Source type:** a case-insensitive regex on `digitalsourcetype/(trainedAlgorithmicMedia|compositeWithTrainedAlgorithmicMedia)\b`. Report the canonical casing from `SOURCE_TYPES`.
  - **Generator:** gather candidate strings, which are `$exif_software` plus every `xmp:CreatorTool` value in either the attribute or the element form (regex). Then match each `GENERATORS` name as a case-insensitive whole word in those strings only.
  - **PNG:** only when `$bytes` starts with the PNG signature. Walk the chunks from offset 8. Stop if a declared length runs past the end, and stop at `IEND`. For `tEXt`/`iTXt`/`zTXt`, the keyword is the data up to the first `\0`. Match it exactly against `PNG_KEYWORDS`. CRCs aren't checked.
  - Use the `/iu` flags on the generator regex, because `DALL·E` is not ASCII.
  - Order the signals source type first, then generator, then PNG text. De-duplicate by `type|value`.
  - Use only `preg_*`, `substr` and `unpack`, so the class stays free of WordPress.

- [ ] **Step 4:** Run `vendor/bin/phpunit --filter AiSignals`. Expected: PASS, 11 tests.
- [ ] **Step 5:** Stop. Don't commit.

---

### Task 2: Pure answer handling and findings — `Ai_Answer`, `Ai_Image_Rules`

**Files:**
- Create: `plugins/lwtv-plugin/php/media/build/class-ai-answer.php`
- Create: `plugins/lwtv-plugin/php/debugger/build/class-ai-image-rules.php`
- Modify: `plugins/lwtv-plugin/php/debugger/build/class-issue-registry.php`. Add two issues under a new `/* Media (the ai_images check). */` comment.
- Create: `tests/unit/Media/AiAnswerTest.php`
- Create: `tests/unit/Debugger/AiImageRulesTest.php`
- Modify: `tests/bootstrap.php`. Add requires for both classes.

**Interfaces:**
- Consumes: `Ai_Signals::summary( array $signals ): string` (Task 1). `Findings::make( int $post_id, string $post_type, string $issue_type, string $message = '', array $context = array() ): array` (existing).
- Produces:
  - `namespace LWTV\Media\Build; class Ai_Answer`
    - `const ANSWERS = array( 'yes', 'no', 'unsure' );`
    - `public static function normalize( mixed $raw ): string`. Returns one of `ANSWERS`, or `''` for anything else.
    - `public static function should_record( string $stored, string $submitted ): bool`. True when `$submitted` normalizes to a valid answer that differs from `$stored`.
  - `namespace LWTV\Debugger\Build; class Ai_Image_Rules`
    - `const FLAGGED = 'media-ai-flagged';` and `const DISPUTED = 'media-ai-disputed';`
    - `public static function evaluate( array $candidate ): array`. The candidate is `array{post_id: int, signals: list<array{type,value}>, answer: string, answered_by: string, answered_on: string, attribution: string}`. Returns zero or one finding (`post_type` `attachment`).
  - Issue registry: `'media-ai-flagged' => array( 'level' => 'media', 'message' => 'Image is flagged as AI-generated.' )` and `'media-ai-disputed' => array( 'level' => 'media', 'message' => 'The check found AI signals, but an editor said it is not AI.' )`. There's no `fix` key, so neither is repairable.

**Rules (exact behaviour):**

| signals | answer | finding |
|---|---|---|
| any | `no` | DISPUTED |
| any | `yes` / `unsure` / `''` | FLAGGED |
| none | `yes` | FLAGGED |
| none | `no` / `unsure` / `''` | none |

Messages are pieces joined with ` · `:

- **FLAGGED:** `Flagged as AI`, then `summary` (when there are signals), then `Source: {attribution}` or `No attribution`, then one of:
  - `Awaiting an answer` (when the answer is `''`)
  - `{answered_by} said AI on {answered_on}`
  - `{answered_by} wasn't sure on {answered_on}`
- **DISPUTED:** `Editor said not AI`, then `summary`, then the source piece, then `{answered_by} said not AI on {answered_on}`.

- [ ] **Step 1: Write the failing tests.**

`tests/unit/Media/AiAnswerTest.php`:

```php
public function test_normalize_accepts_only_known_answers(): void {
	$this->assertSame( 'yes', Ai_Answer::normalize( 'yes' ) );
	$this->assertSame( 'unsure', Ai_Answer::normalize( ' unsure ' ) );
	$this->assertSame( '', Ai_Answer::normalize( 'YES please' ) );
	$this->assertSame( '', Ai_Answer::normalize( array( 'yes' ) ) );
}
public function test_changed_answer_is_recorded(): void {
	$this->assertTrue( Ai_Answer::should_record( '', 'no' ) );
	$this->assertTrue( Ai_Answer::should_record( 'yes', 'no' ) );
}
public function test_unchanged_answer_is_not_recorded(): void {
	$this->assertFalse( Ai_Answer::should_record( 'no', 'no' ) );
}
public function test_invalid_submission_is_not_recorded(): void {
	$this->assertFalse( Ai_Answer::should_record( 'yes', '' ) );
	$this->assertFalse( Ai_Answer::should_record( 'yes', 'maybe' ) );
}
```

`tests/unit/Debugger/AiImageRulesTest.php`. Use a `candidate( array $over )` helper with defaults `post_id 42`, `signals [source_type trainedAlgorithmicMedia]`, `answer ''`, `answered_by 'Mika'`, `answered_on 'December 29, 2026'`, `attribution 'Netflix'`.

```php
public function test_signals_unanswered_are_flagged_and_awaiting(): void {
	$f = Ai_Image_Rules::evaluate( $this->candidate( array() ) );
	$this->assertSame( 'media-ai-flagged', $f[0]['issue_type'] );
	$this->assertSame( 'attachment', $f[0]['post_type'] );
	$this->assertSame( 'Flagged as AI · AI source type: trainedAlgorithmicMedia · Source: Netflix · Awaiting an answer', $f[0]['message'] );
}
public function test_signals_and_editor_no_is_disputed_with_who_and_when(): void {
	$f = Ai_Image_Rules::evaluate( $this->candidate( array( 'answer' => 'no' ) ) );
	$this->assertSame( 'media-ai-disputed', $f[0]['issue_type'] );
	$this->assertSame( 'Editor said not AI · AI source type: trainedAlgorithmicMedia · Source: Netflix · Mika said not AI on December 29, 2026', $f[0]['message'] );
}
public function test_editor_yes_without_signals_is_flagged(): void {
	$f = Ai_Image_Rules::evaluate( $this->candidate( array( 'signals' => array(), 'answer' => 'yes', 'attribution' => '' ) ) );
	$this->assertSame( 'Flagged as AI · No attribution · Mika said AI on December 29, 2026', $f[0]['message'] );
}
public function test_unsure_with_signals_says_so(): void {
	$this->assertStringEndsWith( "Mika wasn't sure on December 29, 2026", Ai_Image_Rules::evaluate( $this->candidate( array( 'answer' => 'unsure' ) ) )[0]['message'] );
}
public function test_no_signals_and_no_yes_is_silent(): void {
	foreach ( array( '', 'no', 'unsure' ) as $answer ) {
		$this->assertSame( array(), Ai_Image_Rules::evaluate( $this->candidate( array( 'signals' => array(), 'answer' => $answer ) ) ) );
	}
}
public function test_missing_post_id_is_silent(): void {
	$this->assertSame( array(), Ai_Image_Rules::evaluate( $this->candidate( array( 'post_id' => 0 ) ) ) );
}
public function test_media_issues_are_registered_and_not_fixable(): void {
	$this->assertSame( 'media', Issue_Registry::level( 'media-ai-flagged' ) );
	$this->assertSame( 'media', Issue_Registry::level( 'media-ai-disputed' ) );
	$this->assertFalse( Issue_Registry::is_fixable( 'media-ai-disputed' ) );
}
```

- [ ] **Step 2:** Run `vendor/bin/phpunit --filter 'AiAnswer|AiImageRules'`. Expected: FAIL.
- [ ] **Step 3:** Implement both classes and the two registry entries as specified above. `Ai_Image_Rules` builds the message itself and passes it to `Findings::make()`. Context is `array( 'answer' => $answer )`.
- [ ] **Step 4:** Run `vendor/bin/phpunit`. Expected: the full suite passes. This also covers the existing `IssueRegistryTest` and `FindingsTest`.
- [ ] **Step 5:** Stop. Don't commit.

---

### Task 3: Upload hook, attachment field, saving — WordPress glue

**Files:**
- Create: `plugins/lwtv-plugin/php/media/class-ai-check.php`
- Create: `plugins/lwtv-plugin/php/_components/class-media.php` (a component whose `init()` calls `( new \LWTV\Media\Ai_Check() )->init()`)
- Modify: `plugins/lwtv-plugin/php/class-plugin.php`. Add `_Components\Media::class` to `core_components()`, in alphabetical position after `Grading`.
- Modify: `plugins/lwtv-plugin/php/_components/class-features.php:236-245`. Reword the Attribution `helps` to `Where did this image come from? The outlet, photographer, or "self" if an editor took it.`
- Modify: `plugins/lwtv-plugin/php/docs/build/class-meta-registry.php`. Add the four keys under `// Media.`, each with `post_types => array( 'attachment' )` and `writer => 'Media\Ai_Check'`. Labels and descriptions:
  - `lwtv_ai_signals`: AI Signals — "AI-generation evidence read from the uploaded file's metadata. Absent when none was found."
  - `lwtv_ai_answer`: Is AI? — "The editor's answer: yes, no or unsure."
  - `lwtv_ai_answered_by`: AI Answered By — "User ID of whoever last changed the answer."
  - `lwtv_ai_answered_at`: AI Answered At — "Unix time the answer last changed."

**Interfaces:**
- Consumes: `Ai_Signals::detect()`, `Ai_Signals::summary()`, `Ai_Signals::READ_LIMIT` (Task 1). `Ai_Answer::normalize()`, `Ai_Answer::should_record()`, `Ai_Answer::ANSWERS` (Task 2).
- Produces: `namespace LWTV\Media; class Ai_Check` with these constants. Task 4 reads them.
  - `const META_SIGNALS = 'lwtv_ai_signals'`
  - `const META_ANSWER = 'lwtv_ai_answer'`
  - `const META_BY = 'lwtv_ai_answered_by'`
  - `const META_AT = 'lwtv_ai_answered_at'`

**Behaviour:**

- `init()` hooks:
  - `add_action( 'add_attachment', [ $this, 'check_upload' ] )`
  - `add_filter( 'attachment_fields_to_edit', [ $this, 'add_field' ], 10001, 2 )`. 10001 puts it right after Attribution (10000).
  - `add_action( 'edit_attachment', [ $this, 'save_field' ] )`
- `check_upload( int $attachment_id ): void`:
  - Return early unless the MIME type starts with `image/`.
  - Path: `wp_get_original_image_path( $attachment_id ) ?: get_attached_file( $attachment_id )`. Return early if it's unreadable.
  - Read the bytes with `file_get_contents( $path, false, null, 0, Ai_Signals::READ_LIMIT )`.
  - `$software`: when `function_exists( 'exif_read_data' )` and the MIME type is JPEG or TIFF, use `(string) ( @exif_read_data( $path )['Software'] ?? '' )`, with a phpcs ignore that gives the reason (corrupt EXIF warns).
  - Save `META_SIGNALS` only when `detect()` returns something.
- `add_field( array $fields, \WP_Post $post ): array`:
  - Images only.
  - Add `lwtv_ai_answer` with `label` `Is this image AI-generated?` and `input => 'html'`. The HTML is three radios named `attachments[{ID}][lwtv_ai_answer]` with values from `Ai_Answer::ANSWERS`, labelled Yes / No / Not sure, with the stored answer checked. Escape everything.
  - When signals exist: a `<p class="lwtv-ai-warning">` before the radios, reading `This file's metadata says it may be AI-generated: {summary}`. Inline style `border-left:4px solid #dba617;padding-left:8px;`, the WP admin warning colour, so no SCSS build is needed.
  - When signals exist and there's no answer, add `Please answer before using this image.`
  - `helps`: `Recorded with your name for the AI image report.`
- `save_field( int $attachment_id ): void`:
  - Return unless `current_user_can( 'edit_post', $attachment_id )`.
  - Read `$_REQUEST['attachments'][ $id ]['lwtv_ai_answer']` the same way the Attribution save does, including the same NonceVerification ignore. The compat AJAX and post.php check their own nonces.
  - When `should_record( stored, submitted )`: update `META_ANSWER`, then set `META_BY` to `get_current_user_id()` and `META_AT` to `time()`.

- [ ] **Step 1:** Implement the files above.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter MetaRegistry`. Expected: PASS. A failure lists any meta key that was written but isn't registered.
- [ ] **Step 3: Live check — AI PNG.** On lwtv.local, using the cookie-gated worktree theme from the `reference_local_wpcli_setup` memory, write a scratchpad PHP script that saves a tiny valid PNG with a `tEXt` `parameters` chunk. Upload it through Media → Add New. Then:
  - `wp post meta get <id> lwtv_ai_signals` returns the `png_text` signal.
  - The attachment details show the warning and the three radios.
- [ ] **Step 4: Live check — answering.** Pick "No" in the media modal (it saves through compat AJAX). Then:
  - `wp post meta list <id>` shows `lwtv_ai_answer=no`, `lwtv_ai_answered_by` = your user ID, and `lwtv_ai_answered_at` set.
  - Changing only the alt text and saving leaves `lwtv_ai_answered_at` unchanged.
- [ ] **Step 5: Live check — ordinary images.**
  - A plain JPEG produces no `lwtv_ai_signals` meta, and the radios show with no warning.
  - A PDF upload shows no AI field.
- [ ] **Step 6: Live check — scaled image (Review Focus 5).** Generate a PNG over 2560px wide with the `parameters` chunk and upload it.
  - `lwtv_ai_signals` is set, even though the attached file becomes `-scaled`.
- [ ] **Step 7:** Run `composer lint` on the new and changed files. Expected: clean.
- [ ] **Step 8:** Stop. Don't commit. Delete the scratchpad test uploads from lwtv.local, using trash, which is reversible.

---

### Task 4: The AI Images tools tab and Data Health

**Files:**
- Create: `plugins/lwtv-plugin/php/debugger/collect/class-ai-image-collector.php`
- Create: `plugins/lwtv-plugin/php/debugger/class-media.php`
- Modify: `plugins/lwtv-plugin/php/admin-menu/class-validation.php`. Add a `TOOL_TABS` entry `ai_images`, after `character_checker`.
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-debug.php`. Add `get_checks()` entry `ai_images` (feeds `wp lwtv debug` only).
- Modify: `plugins/lwtv-plugin/php/wp-cli/cli-generate.php`. Add `find_ai_images()` to Friday in `run_debug_checker()`, so the weekly rotation runs it and Data Health doesn't call it stale. *(Added after the final review.)*
- Modify: `.github/phpstan/phpstan-baseline.neon`, only if needed (Step 4).
- Modify: `docs/architecture/validation-screen.md`. Add one line to the list of checks, if the doc has one. Otherwise add a short "AI Images" note under the tab registry.

**Interfaces:**
- Consumes: `Ai_Image_Rules::evaluate()` (Task 2). The `Ai_Check::META_*` constants (Task 3). `Scan::finish( array $check, array $findings, bool $is_recheck, ?callable $to_rows = null ): array` (existing).
- Produces:
  - `namespace LWTV\Debugger\Collect; class Ai_Image_Collector`
    - `public function candidate_ids(): array<int>`
    - `public function collect( array $ids ): array`. Returns candidates in the shape of `Ai_Image_Rules::evaluate()`.
  - `namespace LWTV\Debugger; class Media`
    - `const FINDINGS_AI = 'lwtv_debug_ai_images'`
    - `public function find_ai_images( $items = array() ): array`

**Behaviour:**

- `candidate_ids()` is **one** `$wpdb` query. Don't use `WP_Query` with an OR of `meta_query` EXISTS clauses, because that becomes N joins.

```sql
SELECT DISTINCT pm.post_id FROM {postmeta} pm
INNER JOIN {posts} p ON p.ID = pm.post_id
WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
  AND ( pm.meta_key = 'lwtv_ai_signals' OR ( pm.meta_key = 'lwtv_ai_answer' AND pm.meta_value = 'yes' ) )
```

- `collect()` reads, per ID:
  - signals (`(array) get_post_meta`)
  - answer (`Ai_Answer::normalize`)
  - `answered_by`: the `display_name` of `get_userdata( META_BY )`, or `Someone` when the user is gone
  - `answered_on`: `date_i18n( get_option( 'date_format' ), META_AT )`, or `''`
  - `attribution` (`lwtv_attribution`)
- `find_ai_images()` mirrors `Dupes::find_duplicates()`:
  - A recheck narrows to `wp_list_pluck( $items, 'id' )`.
  - It evaluates each candidate and returns `Scan::finish( array( 'scope' => 'ai_images', 'findings' => self::FINDINGS_AI, 'label' => 'AI Images' ), $findings, $is_recheck )`, using the default rows.
- `TOOL_TABS['ai_images']`:
  - `severity` `backlog`, `name` `AI Images`, `option` `ai_images`, `findings` `Media::FINDINGS_AI`, `scanner` `array( Media::class, 'find_ai_images' )`, `column` `Image`
  - `desc`: `Uploaded images whose metadata says they may be AI-generated, or that an editor marked as AI, and any an editor said were not AI despite the evidence.`
  - `clean`: `No uploaded images are flagged as AI.`
  - `dirty`: `array( 'The following image is flagged as AI or disputed.', 'The following images are flagged as AI or disputed.' )`
- `get_checks()['ai_images']`:
  - `findings`, `status` and `scanner` match the tab
  - `running`: `Running AI image check...`
  - `clean`: `No uploaded images are flagged as AI.`
  - `dirty`: `image(s) flagged as AI or disputed.`
  - `done`: `AI image check complete.`

- [ ] **Step 1:** Implement the collector, the scanner and both registry entries.
- [ ] **Step 2: Live check — CLI.** With Task 3's test image still answered "No", run `wp lwtv debug ai_images`. Expected: 1 finding, and its message starts `Editor said not AI ·` and names you.
- [ ] **Step 3: Live check — admin.**
  - The tools page shows an **AI Images** tab with the row, and the row's edit link opens the attachment.
  - The Data Health dashboard widget lists it under **Backlog**.
  - Re-answering "Yes" and choosing Recheck changes the row to `Flagged as AI · … Mika said AI on …`.
- [ ] **Step 4:** Run `TMPDIR=<scratchpad>/phpstan-tmp composer analyse`.
  - If the only new errors are baseline count/shape drift caused by the `TOOL_TABS` key, regenerate with `TMPDIR=… composer analyse:baseline` and review the baseline diff. It should touch only the `TOOL_TABS`-related entries.
  - Fix any other error in code.
- [ ] **Step 5:** Run `vendor/bin/phpunit`, then `composer lint`. Expected: both clean.
- [ ] **Step 6:** Stop. Don't commit. Report to the user that the change is ready for their review and commit, then the PR into `release/8.3.2`.

---

## Revision: ask on every upload (Tasks 5–8)

**Spec:** the "Revision (2026-12-29): ask on every upload" section of the spec. Live test case: attachment 100500 (`Gemini_Generated_Image_…`, IPTC `trainedAlgorithmicMedia`), uploaded into show 100471 with no warning shown.

Facts this rests on, checked against WP 7.2 core on lwtv.local:

- **Media modal.** `wp.Uploader` copies and proxies its methods at construction, so patching `prototype.success` misses existing uploaders. Hook `wp.Uploader.queue` instead. Each upload's attachment is added to it, then `set( { …response.data, uploading: false } )`.
- **Media → Add New.** `handlers.js` binds plupload `FileUploaded` on the global `uploader`. `response.response` is the attachment ID, possibly wrapped in `<pre>`.
- **Block editor.** Direct uploads are `apiFetch` `POST /wp/v2/media`. Later `POST /wp/v2/media/{id}` and `…/{id}/sideload` must not prompt.

### Task 5: Pure prompt payload and body check — `Ai_Prompt`

**Files:**
- Create: `plugins/lwtv-plugin/php/media/build/class-ai-prompt.php`
- Test: `tests/unit/Media/AiPromptTest.php`
- Bootstrap: add a require.

**Produces:** `namespace LWTV\Media\Build; class Ai_Prompt`

- `payload( array $in ): array`
  - Input: `id`, `title`, `filename`, `thumb`, `signals`, `answer`, `attribution`.
  - Output: `array{id:int,title:string,filename:string,thumb:string,warning:string,answer:string,attribution:string}`.
  - `warning` is `Ai_Signals::summary()`, or `''`. `answer` goes through `Ai_Answer::normalize`.
- `errors( array $body ): array<string,string>`
  - `answer` must normalize to a valid answer, otherwise `answer => 'Choose Yes, No or Not sure.'`.
  - `attribution`, when present, must be a string, otherwise `attribution => 'Attribution must be text.'`.

Tests:
- `test_payload_carries_warning_from_signals`
- `test_payload_without_signals_has_empty_warning`
- `test_payload_normalizes_a_bad_stored_answer`
- `test_errors_require_a_valid_answer`
- `test_errors_accept_answer_without_attribution`
- `test_errors_reject_non_string_attribution`

### Task 6: Shared save and REST routes

**Files:**
- Modify: `php/media/class-ai-check.php`. Extract `public static function record_answer( int $id, string $submitted ): bool`, which normalizes, runs `should_record`, writes the three meta keys and calls `refresh_report`. `save_field()` calls it.
- Create: `php/media/class-ai-prompt-rest.php`. `Ai_Prompt_Rest` with `register()` hooking `rest_api_init`.
  - Route: `lwtv/v1` `/media-ai/(?P<id>\d+)`, with `show_in_index => false`.
  - Permission: `current_user_can( 'edit_post', id )` and `wp_attachment_is_image( id )`.
  - GET returns `Ai_Prompt::payload()`.
  - POST reads `get_json_params()`. On `Ai_Prompt::errors()` it answers 400 `lwtv_ai_answer_invalid` with the errors. Otherwise it saves Attribution with `sanitize_text_field` when given, calls `record_answer`, and returns the payload.
- Modify: `php/rest-api/schemas/class-admin-schema.php`. Add `ai_answer()` (a route schema keyed like the payload) and `ai_answer_args()` (documented-only `answer` enum and `attribution` string).
- Modify: `tests/unit/Rest_API/RouteSchemasTest.php`. Add `ai_answer` to the admin `schemas()` list, and `ai_answer_args` to `documented_args()` and to `test_admin_body_args_are_never_core_required`.

Write these tests first. They fail because the methods are missing.

- Modify: `php/_components/class-media.php`. Call `( new Ai_Prompt_Rest() )->register()`.

Verify live: a GET and POST as an editor through `wp eval` with `rest_do_request`. A bad answer gives 400. A good one updates the meta.

### Task 7: The pop-up

**Files:**
- Create: `plugins/lwtv-plugin/php/media/assets/ai-prompt.js`, plain JS with no build step.
- Modify: `class-ai-check.php`. Enqueue it on `wp_enqueue_media`, and on `admin_enqueue_scripts` when the hook is `media-new.php`, for users who can `upload_files`.
  - Dependencies: `wp-api-fetch` and `jquery`.
  - `wp_localize_script( 'lwtv-ai-prompt', 'lwtvAiPrompt', { path: '/lwtv/v1/media-ai/', i18n: {...} } )`. All copy goes in `i18n`.

**Behaviour:**
- `queue( id )` ignores repeats (a `Set`). Images are shown one at a time, in upload order.
- Each image is fetched with GET first. A 403 or 404, which covers non-images, skips it silently.
- The `<dialog>` is `aria-labelledby` its heading. Its content:
  - heading "Is this image AI-generated?"
  - "2 of 5" when more than one image is waiting
  - thumbnail (`alt=""`, since the file name is shown as text) and file name
  - the warning paragraph, when there is one, styled like the field's
  - a fieldset/legend with the radios
  - an Attribution text input with a `<label>`
  - buttons Save (`disabled` until a radio is checked) and Skip
- Escape or Skip moves to the next image, except for a flagged image, which must be answered.
- A POST error shows its message inside the dialog and keeps it open.
- On success it moves to the next image. Focus starts on the first radio, and returns to wherever it was before the dialog opened once the queue is empty.
- Hooks:
  1. `wp.apiFetch.use`: on a `POST` whose `path` or `url` matches `/wp/v2/media` with nothing after it but `?…`, queue the response `id` when `media_type === 'image'`.
  2. `wp.Uploader.queue.on( 'add' )`: on the attachment's `change:uploading` to false, with an `id` and type `image`, queue it.
  3. On `media-new.php`, using a jQuery ready callback: `uploader.bind( 'FileUploaded' )`, which parses the ID out of an optional `<pre>`.

Run `npm run lint:js` and fix any style issues with `npm run fix:js` (after `nvm use`).

### Task 8: Live checks and close

- Upload an image with the Gemini IPTC tag (a copy of 100500's file) in the **block editor** on a post, through an Image block upload. The pop-up shows the warning. Save "Yes" and confirm the meta and the AI Images row.
- Upload in the **media modal**, using a show's featured image. The pop-up appears.
- Upload on **Media → Add New** with three images at once. It shows "1 of 3", "2 of 3", "3 of 3", and Skip works.
- Re-saving alt text after answering opens no second pop-up.
- Keyboard only: Tab reaches every control, Escape closes, and focus returns afterwards.
- `vendor/bin/phpunit`, `composer lint`, `composer analyse` (with TMPDIR set) and `npm run lint:js` are all clean. Then run the final whole-branch review again.
