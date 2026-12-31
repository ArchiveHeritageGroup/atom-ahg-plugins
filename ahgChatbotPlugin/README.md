# ahgChatbotPlugin - Ask the Archive

A public assistant that answers questions from the published catalogue and links every answer to the records it came from.

The plugin is self-contained. It touches no base AtoM file and does not depend on the AHG theme or on ahgAIPlugin. It needs atom-framework v2.18.47 or later (the AI gateway client, `SearchAccessFilterService` and `AhgSettingsService`) and ahgCorePlugin, whose fetch wrapper adds the CSRF header.

## What it does

- A launcher button on every HTML page, injected by the plugin itself. It opens a chat panel. On a description page, a question like "who made this?" is taken to mean that record.
- Retrieval comes from three paths, merged by reciprocal rank fusion (each path adds 1/(60 + rank) to a record's score, so a record two paths agree on rises, and a strong exact match is not buried under weaker meaning matches):
  - semantic search over descriptions: Qdrant, with embeddings through the AI gateway;
  - semantic search over **digital object text** - the text AtoM extracts from PDFs and OCR'd scans (the "transcript" property), split into overlapping passages of about 1,000 characters in a second collection, `{collection}_text`. Matching passages are given to the model with their record, only after the record has passed the visibility check;
  - keyword search in AtoM's own search index (`{index}_qubitinformationobject`, host, port and name from `config/search.yml`). It finds exact names, reference codes and years: title, reference code, identifier, scope and content, creator, name, subject and place access points, and the transcript and finding aid text. A token that looks like a code is also tried as an exact reference code or identifier, and a year lifts records whose dates cover it. Matching transcript fragments become passages. The query itself carries the public search filters (published only, and not restricted by security classification, donor agreement or embargo); every hit is still re-checked below. Setting `chatbot_keyword_backend`: `auto` (default) falls back to MySQL full-text on title and scope when the index cannot be reached, `elasticsearch` uses the index only, `mysql` uses MySQL only. Known limit: AtoM's transcript field has no stemming, so plurals inside PDF text match only where the title or scope matches.
- **Visibility is decided on every hit when it is used, never trusted from an index.** A record must be published and not restricted (security classification, donor agreement, full embargo, an active ICIP access restriction or access-blocking cultural notice inherited from ancestors, or an ODRL "use" prohibition). If the check cannot run, nothing is returned.
- Generation goes through the AHG AI gateway only. No provider setting can send it elsewhere.
- Limits are checked before any model call:
  - questions longer than 1000 characters are refused;
  - each IP may ask 10 a minute and 100 a day (APCu);
  - the installation has a daily cap (`chatbot_daily_cap`).
- Privacy (POPIA):
  - e-mail addresses, phone numbers and SA ID numbers are masked before a question is logged;
  - no IP address is stored;
  - logs are deleted after `chatbot_retention_days`.
- Questions about visiting, opening times, contacts and services are answered from the institution's own public information: the repository records (opening times, access, services, and the repository's contacts, primary first) and the static pages in `chatbot_info_pages`. Contact details of donors, rights holders, authority records and users are never read.
- A second tab, **Help using the site**, answers how-to questions from the help articles of ahgHelpPlugin. It reads them only, and the tab appears only when those articles are installed. Both audiences get an allow-list of categories, so internal material (Technical, Plugin Reference, Reference) never reaches the assistant:
  - visitors and researchers: `chatbot_help_categories_public`;
  - editors, contributors and administrators: `chatbot_help_categories_staff`.
- Each answer has a "Was this helpful?" rating. The admin page (`/chatbot/admin`) shows usage and lists the questions that found no records or were rated unhelpful, which shows what visitors look for and cannot find.
- Other plugins can open the panel with `window.AhgChatbot.open('question', 'collection' | 'help')`, for example a voice "ask" command.

## Install

```bash
cd /usr/share/nginx/archive/atom-framework
php bin/atom extension:install ahgChatbotPlugin   # links it, loads database/install.sql, enables it
cd .. && php symfony cc
```

Then build the index: descriptions, then digital object text (`--skip-text` to leave the text out). If ahgAIPlugin has already built `{db}_io_nomic`, that index is used as it is; the text collection is created on first run.

```bash
php symfony chatbot:index --prune
```

## Cron

```cron
# nightly: index new or changed descriptions, drop unpublished ones
30 2 * * * www-data cd /usr/share/nginx/archive && php symfony chatbot:index --prune
# daily: delete conversations past the retention period
45 2 * * * www-data cd /usr/share/nginx/archive && php symfony chatbot:purge-logs
```

## Settings (`ahg_settings`, group `chatbot`)

| Key | Default | Meaning |
| --- | --- | --- |
| chatbot_enabled | 1 | Master switch |
| chatbot_public | 1 | 0 = logged-in users only |
| chatbot_daily_cap | 1000 | Questions per day for the whole installation |
| chatbot_retention_days | 30 | Days a conversation is kept |
| chatbot_model | (gateway default) | Chat model on the gateway, e.g. qwen3:8b |
| chatbot_keyword_backend | auto | Keyword path: auto (search index, MySQL if it is down), elasticsearch, mysql |
| chatbot_button_label | Ask the archive | Launcher text |
| chatbot_notice | (AI notice) | Shown under the conversation |
| chatbot_info_pages | contact,about,accessibility | Static pages used for visiting and contact questions |
| chatbot_help_categories_public | Public Access,Browse & Search,Research,Viewers & Media | Help categories for visitors and researchers |
| chatbot_help_categories_staff | (public list plus User Guide, User Manual, Admin & Settings, Collection Mgmt, Import/Export, Rights, Compliance, Exhibitions, GLAM Sectors, Labels & Forms, AI & Automation) | Help categories for editors, contributors, administrators |
| chatbot_text_collection | {collection}_text | Qdrant collection for digital object text passages |
| chatbot_qdrant_url | http://localhost:6333 | Vector store |
| chatbot_vector_collection | {db}_io_nomic | Qdrant collection |

The gateway API key comes from the framework's gateway settings (`AiGatewayClient::fromSettings()`).

## Check

```bash
php atom-ahg-plugins/ahgChatbotPlugin/testing/visibility-check.php
```

This is read only. It confirms that drafts, restricted records and missing ids never pass the filter, that every hit is published, and that masking and the length limit work. Run it before every release of this plugin.

The keyword and fusion check needs no database. Give it the search URL (host plus index name) to also send one read-only query to the index:

```bash
php atom-ahg-plugins/ahgChatbotPlugin/testing/keyword-fusion-check.php http://localhost:9200/archive
```

Two more checks cover what the visibility check cannot. Run both before every release of this plugin, and on a site after updating it:

```bash
bash atom-ahg-plugins/ahgChatbotPlugin/testing/acl-deny-check.sh
bash atom-ahg-plugins/ahgChatbotPlugin/testing/forged-request-check.sh https://your-site
```

- `acl-deny-check.sh` tests AtoM's own group and user permissions. It sends `acl-deny-check.php` to php-fpm as www-data, so ACL is enforced (the php command line skips it). The script picks a published record that anonymous visitors can read. Inside a transaction, it denies the anonymous group read on that record, then readReference. It confirms the chatbot, the Collection Assistant and the shared access check all refuse the record, then rolls the transaction back, so nothing is kept. Run it as a user in the www-data group, not as root. Pass the php-fpm socket as the first argument if it is not `/run/php/php8.3-fpm.sock`.
- `forged-request-check.sh` sends hand-made requests, the kind the page itself never sends:
  - It checks that malformed session ids are replaced.
  - It checks that a conversation history forged in the request is ignored.
  - It checks that ratings only work within their own conversation.
  - It checks that a POST from another site is refused.

  It asks one real question, which is logged like any visitor's and makes one AI gateway call, so run it between 06:00 and 18:00. To test the local server under its public name, set `RESOLVE=host:443:127.0.0.1`.
