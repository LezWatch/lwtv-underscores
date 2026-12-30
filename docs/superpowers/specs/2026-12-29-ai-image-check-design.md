# AI image check on upload — design

Date: 2026-12-29 · Size: small change (short design)

## Why

We want an internal record of which uploaded images are AI-generated. We also want to know when an outlet's press material (Netflix and the like) turns out to be AI. Editors often can't tell by looking, so the file's own metadata is the evidence. The editor's answer is the record, and when the two disagree, someone should look.

Nothing is disclosed on the front end. The `radermacher-ai-media-marker` plugin labels images for readers. We only keep the record internally.

## Goals

- When an image is uploaded, read its metadata for AI signals and save what was found on the attachment.
- In the attachment details, ask the editor "Is this image AI-generated?" next to Attribution. Record the answer, who gave it, and when.
- When the check found signals, show a warning on the field that names them.
- Prompt for Attribution (the existing free-text `lwtv_attribution`) in the same place, since an alert is only useful if it says where the image came from.
- A tools tab, surfaced in Data Health, that lists:
  1. images flagged as AI (by the check or by an editor), and
  2. images where the check said AI and an editor said no, with **who** said no and when.

## Non-goals

- No front-end labels, badges or captions.
- No backfill or scan of existing images. Only new uploads are checked.
- No per-outlet counting, and no structured source field. Attribution stays free text, because sources are messy ("self" means an editor took the photo).
- No dashboard nag for a missing Attribution. *(My call.)*
- No blocking of uploads, and no required fields.

## Anti-goals

- Sending images to an outside service. There's no Gemini and no detector API. The check reads only the file itself.
- Flagging ordinary screencaps. Image content is never guessed at, so a stripped file is simply unflagged.
- An editor's "no" erasing the evidence. The check's result and the editor's answer are stored separately, and neither overwrites the other.

## Approaches (picked: C)

- **A. A field in the attachment details only.** Cheap. Editors who drop an image straight into a block may never see it.
- **B. A blocking pop-up after upload.** Can't be missed, but it needs JavaScript on two upload paths: the media modal (plupload) and the block editor's direct REST uploads. That's fragile across WordPress releases.
- **C. A, with Data Health as the safety net (chosen).** Flagged images stay listed until someone looks, so a missed prompt doesn't vanish.

Detection had one sensible approach: metadata only. A vision model guessing at pixels would be unreliable and would flag screencaps.

## Design

**Detection: a pure transform, test-first.** A `build/` class takes the raw bytes or strings read from the file and returns a list of signals. Each signal has a type and a value, for example `{ type: 'source_type', value: 'trainedAlgorithmicMedia' }`. It looks for:

- the IPTC digital source type `trainedAlgorithmicMedia` or `compositeWithTrainedAlgorithmicMedia`. This is in XMP, and inside C2PA manifests, which embed the same IPTC URI. Searching the file for that URI catches both.
- known generator names in the EXIF/XMP `Software` or `CreatorTool` fields (Midjourney, DALL·E, Firefly, Stable Diffusion, Imagen and so on). This is a list the builder keeps.
- Stable Diffusion and ComfyUI PNG text chunks (`parameters`, `prompt`, `workflow`).

A C2PA manifest on its own is **not** a signal. Real cameras sign photos too.

**WordPress glue.** When an image attachment is added, read the **original** file and save the signals. With big-image scaling, `wp_get_original_image_path()` is the original, not the `-scaled` copy, which has lost the metadata. Nothing is saved when there are no signals.

**Meta** (all on `attachment`, and all added to `Meta_Registry`, or CI fails):

- `lwtv_ai_signals`: the list of signals found. Empty or absent means nothing was found.
- `lwtv_ai_answer`: `yes`, `no` or `unsure`. The `unsure` option is *my call*, for editors who can't tell.
- `lwtv_ai_answered_by`: the user ID.
- `lwtv_ai_answered_at`: when they answered.

**Field.** Added through `attachment_fields_to_edit` and saved on `edit_attachment`, the same way Attribution is (`_Components\Features`). It's a radio for Yes / No / Not sure. When signals exist, a warning above it lists what was found. The Attribution label and help text are reworded to ask where the image came from (outlet, photographer, or "self").

**Tools tab.** A new `TOOL_TABS` entry with `backlog` severity (*my call*: confirmed AI images stay listed as the record, so `attention` would never clear). It is one table, and the Problem column says which of these two a row is:

- *Flagged as AI.* Signals found or answer `yes`. Unanswered images with signals are shown as "awaiting answer".
- *Editor said not AI.* Signals found and answer `no`. Shows the editor's display name and the date.

Each row shows the title, edit and view links (the shared table renderer; no thumbnail, *my call*), and the Problem text carries Attribution. Data Health picks the tab up through the existing tier rendering. Adding the key means the PHPStan baseline has to be regenerated.

## Left to the builder

- The exact generator-name list and how the matching works.
- Which hook to use for detection (`add_attachment` or `wp_generate_attachment_metadata`), provided it reads the original file.
- How the tab's scanner queries its rows, provided it joins `wp_posts` so revision duplicates can't appear.
- Wording of the field, the warning and the tab.

## Revision (2026-12-29): ask on every upload

**Why.** In testing, five AI images from social media had no evidence left in the file, because X and Reddit strip metadata. They were also uploaded from the show editor, which never opens the attachment-details pane. So nobody was asked about them. Approach A misses exactly the images we care about, so the decision moves to **approach B: a pop-up after every image upload**, for every image and not only flagged ones. Metadata detection stays as extra evidence inside the pop-up.

**Where it fires.** Three upload paths, all in wp-admin:

- **Block editor direct uploads** (drag into a block, an image or featured-image upload button). An `apiFetch` middleware watches for successful `POST /wp/v2/media`.
- **The media modal** (Add Media, featured image, ACF image fields, the block editor's Media Library button). A hook on `wp.Uploader`'s success.
- **Media → Add New** (`media-new.php`). The plupload `FileUploaded` event.

Non-images are skipped.

**The pop-up.** A native `<dialog>`, one per upload, queued when several are uploaded at once ("2 of 5"). It shows:

- the thumbnail and file name
- the AI-signal warning, when there is one
- the question as Yes / No / Not sure, in a fieldset with a legend
- Attribution as a text field, prefilled
- **Save**, which is disabled until the question is answered

Escape or Skip skips an image with no AI signals. It records nothing, and the attachment-details field is still there later. An image whose metadata flags it as AI must be answered: Skip is hidden and Escape does nothing. *(Your call, after testing: flagged images can't be skipped. "Attribution (optional)" labels the field.)*

**Server.** Two private admin REST routes under the plugin's namespace, with args and schemas like the other admin routes (left out of the public OpenAPI docs by default). Both need `edit_post` on the attachment.

- **GET** returns what the pop-up shows.
- **POST** saves the answer through the same rule as the field (only a change is recorded, with who and when), saves Attribution with `sanitize_text_field`, and re-runs the AI Images scan.

**Built as.** Plain JS in `php/media/assets/`, no build step, like `meilisearch/assets/compare.js`. It's enqueued on `wp_enqueue_media` (which covers the block editor and the modal) and on `media-new.php`.
