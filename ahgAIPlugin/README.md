# AI Tools

AI-powered tools for archival management: Named Entity Recognition (NER), Translation, Summarization, Spellcheck, and LLM Description Suggestions

| | |
|---|---|
| Machine name | `ahgAIPlugin` |
| Version | 2.3.0 |
| Category | ai |
| Licence | AGPL-3.0-or-later |
| Author | The Archive and Heritage Group |

## Features

- ner
- translate
- summarize
- spellcheck
- suggest
- stories of the collection (`/admin/stories`, editors and administrators; Manage menu): a theme, hand-picked records, notes, web pages and PDF or text documents become a short public story written by the AI gateway from published records only (email addresses and long numbers masked). Staff edit it, save a draft or publish it at `/stories/<slug>`, with its records and sources listed. "On this day" writes one from records dated today, else this month. Check: `testing/story-check.js` (test instance, daytime).
- OCR engine choice (`/ai/ocr`, editors see it, administrators change it; Manage menu "OCR engine and flagged strips"): Tesseract stays the default. The vision engine reads each page image through the AHG AI gateway (default model `qwen2.5vl:7b`) in strips of about 1,200 px cut between text lines, with Tesseract as cross-check only. A strip that is much shorter than Tesseract's reading, repeats itself, shares few words with it or drops a line it found is read again by a larger model (default `qwen3.6:27b`); if that also fails the strip is kept, flagged and listed on `/ai/ocr` with both readings until a person marks it checked. Model remarks such as "[Top of image is cut off]" are removed, real bracketed bylines are kept. Tesseract's text is kept at night (18:00-06:00 SAST), for records excluded from AI, without a gateway key, or when the gateway fails. Used by the AI batch OCR job, the IIIF OCR extraction (image masters) and `php bin/atom ai:ocr --slug=<slug> [--dry-run]`. Settings: `ahg_ai_settings` feature `ocr` (`engine`, `vision_model`, `vision_fallback_model`, `vision_timeout`, `tesseract_lang`).
- grounded names (`php bin/atom ai:grounded-entities --ancestor=<slug> [--skip-done] [--dry-run]`, daytime only, or the "Find names in this collection's text" button on `/ai/places`): people, places and organisations in each record's text (OCR text, else transcript, else scope and content), asked of the LLM through the gateway and kept only when printed word for word in the text. They arrive as pending entities in Entity review (AI); nothing is linked automatically.
- place-name review list (`/ai/places?ancestor=<slug>`, editors and administrators; Manage menu "Place names to review (AI)"): the place names found, grouped by printed form (titles ignored, one-letter OCR slips merged), checked against an offline GeoNames gazetteer and the catalogue's place access points: in gazetteer, possible misspelling (85% alike or more) or not in gazetteer. A person marks each as a correct place name, misspelt (with the correct form), not a place, or unsure; the decision covers every record printing that spelling, and records are never changed. CSV download. Administrators load GeoNames country files (`.txt` or `.zip`, CC BY 4.0) by upload there, or with `php bin/atom ai:gazetteer-load <files>`; nothing is fetched from the web.
- NER in Afrikaans, isiZulu and Sesotho (`/ai/ner/languages`, administrators; "Languages" button on the NER review page): each field sent for NER is checked for its language with a local stopword and word-shape profile (one block per line; short lines join the block before). Fields in a language switched on there go to that language's route on the AHG AI gateway (a gateway path, default `/ner/extract`, with `language` and the optional `model` in the request); English, undetected text and languages still off go to the English route as before, in one call. Entities from every language land in the same review queue, with the language shown and stored in `ahg_ner_entity.language`. Every language is off by default: measure its accuracy on a sample of your own records first with `php testing/ner-accuracy.php gold.jsonl ...` (gold sample format in the script header; precision, recall and F1 per type) and record the result in the page's note. Settings: `ahg_ai_settings` feature `ner` (`ner_lang_{af,zu,st}_enabled`, `_route`, `_model`, `_measured`). PDF extraction (`/ner/extract-pdf`) is not routed by language. Check without a database or the gateway: `php testing/ner-language-check.php`.
- check without a database or the gateway: `php testing/ocr-xref-check.php`.

## Requirements

| Component | Version |
|---|---|
| atom framework | `>=1.0.0` |
| atom | `>=2.8` |
| php | `>=8.1` |

## Depends on

- `ahgCorePlugin`

## Optional integrations

These are used when present and are not required:

- `ahgProvenancePlugin`

## Database tables

Creates 31 table(s):

- `ahg_story`
- `actor_face_index`
- `digital_object_faces`
- `ahg_ai_settings`
- `ahg_ai_usage`
- `ahg_ner_extraction`
- `ahg_ner_entity`
- `ahg_ner_entity_link`
- `ahg_ner_settings`
- `ahg_ner_usage`
- `ahg_spellcheck_result`
- `ahg_translation_queue`
- `ahg_translation_log`
- `ahg_llm_config`
- `ahg_prompt_template`
- `ahg_description_suggestion`
- `ahg_ai_batch`
- `ahg_ai_job`
- `ahg_ai_job_log`
- `ahg_ai_pending_extraction`
- `ahg_ai_auto_trigger_log`
- `ahg_donut_extraction`
- `ahg_catalog_draft`
- `ahg_research_session`
- `ahg_research_message`
- `ahg_ai_chatbot_message`
- `ahg_translation_memory`
- `ai_iiif_extraction`
- `ahg_ai_ocr_strip`
- `ahg_gazetteer_place`
- `ahg_ai_place_review`

## Installation

This plugin requires **atom-framework**. It is not optional: the framework
provides `AhgController`, `AtomFramework\*` and the routing and settings
services that this plugin builds on.

```bash
# 1. Fetch into the AtoM plugins directory as a REAL DIRECTORY.
#    A symlink fails the prefix test in pluginsAction.class.php and the
#    plugin is then invisible in the stock admin UI with no error shown.
cd <atom-root>/plugins
git clone --depth 1 --filter=blob:none --sparse \
    https://github.com/ArchiveHeritageGroup/atom-ahg-plugins.git tmp-fetch
cd tmp-fetch && git sparse-checkout set ahgAIPlugin && cd ..
mv tmp-fetch/ahgAIPlugin ./ahgAIPlugin && rm -rf tmp-fetch

# 2. Apply the schema with the framework's installer. It stops on the first
#    error, reports it, and checks every declared table exists. Never use a
#    plain `mysql < install.sql`: it can stop half way without saying so.
cd <atom-root>
php atom-framework/bin/install-plugin-schema.php \
    --database=<database> --user=<user> --password=<password> --plugin=ahgAIPlugin

# 3. Enable it, then clear the cache and reload PHP-FPM.
cd <atom-root>
php symfony cc
sudo systemctl reload php8.3-fpm
```

**Enabling differs by instance shape.** Check which list governs:

```bash
grep -c 'loadPluginsFromDatabase' <atom-root>/config/ProjectConfiguration.class.php
```

- `0` (stock AtoM): plugins load from the serialised `plugins` row in
  `setting_i18n`. The `atom_plugin` table is inert and the admin screen can
  show a plugin as enabled that does not load.
- `1` or more (AHG): `atom_plugin` is the source of truth.

Verify against whichever list governs, not against the admin screen.

## Licence

AGPL-3.0-or-later. Copyright The Archive and Heritage Digital Commons Group (Pty) Ltd.
