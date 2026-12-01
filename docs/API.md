# That Fixed It: API reference

This API lets tools submit troubleshooting conversations to [thatfixedit.info](https://thatfixedit.info) on behalf of a contributor. Examples of such tools: Claude skills, ChatGPT actions, scripts, browser extensions, chat exporters. The conversation can come from **any AI assistant**; each submission says which one (see [`ai_used`](#ai-used)).

Anyone can also **read** the published fixes as JSON, without a key, through the [public read API](#public-read-api): browse, search, filter by tag or type, and sync changes.

Each submission becomes a public page with a short **"The fix"** summary at the top and the full conversation underneath. Search engines can find the page.

- **Base URL:** `https://thatfixedit.info`
- **Format:** JSON in, JSON out (UTF-8)
- **Auth:** per-user API key, sent as a Bearer token
- **Version:** v1 (unversioned paths). Breaking changes will be announced in this file. New response fields may be added at any time, so clients should ignore fields they don't recognise.

<a id="self-hosted"></a>
> **Running your own copy?** The site's code is open source ([README](../README.md)), and everything here applies to any install. The differences:
>
> - **Base URL:** use your install's address (its `base_url` setting) wherever this file says `https://thatfixedit.info`.
> - **Accounts:** there's no sign-up page. An admin creates accounts at `/admin/users` on the site, or on the server with `php bin/create-user.php <username> "Display Name"`. Each user then logs in and generates their own key ([section 1](#1-getting-an-api-key)).
> - **HTTPS:** if `base_url` starts with `https://`, the API refuses requests over plain HTTP (`403`, `"code": "https_required"`). Serving HTTPS is up to you: a TLS certificate on your web server, or a proxy such as Cloudflare in front of it. If Apache gets plain HTTP from a proxy, list the proxy in `trusted_proxies` so the app can tell the original request was HTTPS.
> - **Members-only by default:** a new install has `'auth_only' => true`, so reading needs an account and the public read API and MCP server need a key. Set it to `false` for a public site.
> - **Webhooks:** add `bin/deliver-webhooks.php` to cron (every minute) so failed deliveries are retried.
> - **Cloudflare:** the `User-Agent` block (`error code: 1010`) described below only happens on thatfixedit.info, or on your install if you put it behind Cloudflare too. Send a descriptive `User-Agent` anyway.

---

## Contents

1. [Getting an API key](#1-getting-an-api-key)
2. [Authentication](#2-authentication)
3. [Endpoints](#3-endpoints)
   - [GET /api/me](#get-apime)
   - [GET /api/messages](#get-apimessages)
   - [POST /api/messages/read](#post-apimessagesread)
   - [POST /api/fixes](#post-apifixes)
   - [Script entries](#script-entries)
   - [Article entries](#article-entries)
   - [GET /api/fixes](#get-apifixes)
   - [GET /api/fixes/{id}](#get-apifixesid)
   - [PATCH /api/fixes/{id}](#patch-apifixesid)
   - [DELETE /api/fixes/{id}](#delete-apifixesid)
   - [This worked for me](#worked-for-me)
   - [Version history](#version-history)
   - [Comments](#comments)
   - [Connecting a tool (no copy and paste)](#connecting-a-tool)
   - [Webhooks](#webhooks)
   - [Public read API (no key)](#public-read-api)
   - [OpenAPI description](#openapi)
   - [MCP server (AI assistants)](#mcp-server)
4. [Draft vs. published](#4-draft-vs-published)
   - [AI used (per fix)](#ai-used)
5. [Private-information scan](#5-private-information-scan)
   - [Hate-speech filter](#hate-speech-filter)
6. [Errors](#6-errors)
7. [Limits](#7-limits)
8. [Content formatting](#8-content-formatting)
9. [Examples](#9-examples)
10. [Guidelines for client developers](#10-guidelines-for-client-developers)

---

## 1. Getting an API key

Only approved contributors have accounts: there's no sign-up page, and a site admin creates each account (on `/admin/users`, or on the server with `php bin/create-user.php`). Reading the site needs no account ([public read API](#public-read-api)); posting does.

A user can have several keys, one per tool, each with its own name, so one can be revoked without affecting the others. There are two ways to get one:

**A. The user creates it on the site.**

1. Log in at <https://thatfixedit.info/login>.
2. Go to **Account** (<https://thatfixedit.info/account>) → **API keys**, give the key a name (what it's for) and click **Create API key**.
3. Copy the key. **It is shown only once.** The site stores only a hash of it.

**B. Your tool asks for one, and the user approves it** (no copy and paste). See [Connecting a tool](#connecting-a-tool). Best for tools other people install.

Keys look like `tfi_` followed by 48 lowercase hex characters (52 characters total):

```
tfi_3f9c0a1b2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60
```

On the Account page a user can also:

- See each key's name, when it was created and when it was last used.
- **Revoke** any key. It stops working immediately; the others keep working. (To replace a key, create a new one and revoke the old one.)
- Choose what happens to API submissions: **Save as a draft** (the default) or **Publish automatically**. See [section 4](#4-draft-vs-published).

Up to 20 keys per user. Site admins can revoke all of a user's keys.

> **Client developers:** never hard-code or bundle a key. Ask the user for their own key and store it as a secret, for example in an environment variable such as `THATFIXEDIT_API_KEY` or the OS keychain.

---

## 2. Authentication

Send the key on every request, preferably as a Bearer token:

```http
Authorization: Bearer tfi_3f9c0a1b2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60
```

This header is also accepted:

```http
X-API-Key: tfi_3f9c0a1b2d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60
```

- **HTTPS is required.** Always use an `https://` URL. On thatfixedit.info, Cloudflare answers plain HTTP with a `301` redirect to HTTPS, but by then the key has already crossed the network unencrypted (and many clients turn a redirected `POST` into a `GET`). An install without such a proxy refuses API requests over plain HTTP with `403` and `"code": "https_required"`. Either way, if a key was sent over HTTP, revoke it and create a new one.
- There are no sessions or cookies. Each request is authenticated independently.
- **Send a descriptive `User-Agent`** that names your tool, e.g. `User-Agent: my-fix-uploader/1.0`. thatfixedit.info is behind Cloudflare, which rejects some default library user agents before they reach the API. Python's built-in `urllib` (`Python-urllib/3.x`) is the known case. The result is `403` with the plain-text body `error code: 1010`. curl, `requests`, Node `fetch` and Go's `net/http` currently pass, but setting your own `User-Agent` is the safe choice.
- Requests with a missing, malformed, invalid or revoked key get `401`. Repeated failures from one IP address are temporarily blocked with `429` (see [Limits](#7-limits)).

---

## 3. Endpoints

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/me` | Check a key and find out the user's draft/publish setting |
| `GET` | `/api/messages` | Status updates and notes from admins (held, approved, not approved, removed) |
| `POST` | `/api/messages/read` | Mark messages read |
| `POST` | `/api/fixes` | Submit a new fix |
| `GET` | `/api/fixes` | List your own fixes |
| `GET` | `/api/fixes/{id}` | Read one of your fixes in full |
| `PATCH` | `/api/fixes/{id}` | Change some fields of one of your fixes |
| `DELETE` | `/api/fixes/{id}` | Delete one of your fixes |
| `GET` | `/api/fixes/{id}/revisions` | The saved versions of one of your fixes ([version history](#version-history)) |
| `GET` | `/api/fixes/{id}/revisions/{rev}` | One saved version in full |
| `POST` | `/api/fixes/{id}/comments` | Comment on a fix ([comments](#comments)) |
| `POST` | `/api/fixes/{id}/worked` | Say a published fix (someone else's) worked for you ([this worked for me](#worked-for-me)) |
| `DELETE` | `/api/fixes/{id}/worked` | Take that back |
| `GET` | `/api/webhook` | Your webhook and its recent deliveries ([webhooks](#webhooks)) |
| `PUT` | `/api/webhook` | Set or change your webhook URL |
| `DELETE` | `/api/webhook` | Remove your webhook |
| `POST` | `/api/webhook/test` | Send a test delivery |
| `POST` | `/api/connect` | **No key.** Start [connecting a tool](#connecting-a-tool): get a code for the user to approve |
| `POST` | `/api/connect/token` | **No key.** Poll for the key once the user has approved |
| `POST` | `/mcp` | [MCP server](#mcp-server) for AI assistants (JSON-RPC; key optional) |
| `GET` | `/api/public/fixes` | **No key.** Browse or search published fixes ([public read API](#public-read-api)) |
| `GET` | `/api/public/fixes/{id}` | **No key.** One published fix in full |
| `GET` | `/api/public/tags` | **No key.** Tags with their number of published fixes |

The `/api/fixes/{id}` endpoints work only on **your own** fixes, even with an admin's key (admins act on other people's fixes on the site, which notifies the author). Anyone else's fix, or an ID that doesn't exist, returns `404`.

Unknown paths under `/api/` return `404`, and a wrong method returns `405`, both with a JSON error body.

<a id="reading-public-fixes"></a>
**What the API doesn't do:**

- **Read other people's drafts.** The keyed endpoints cover your own account; the [public read API](#public-read-api) returns published fixes only. (For crawlers, `/sitemap.xml` lists every published fix with its last-modified date, and each fix page carries schema.org `TechArticle` JSON-LD, but the public API is the easier route.)
- **SDKs.** There are no client libraries, but there's an [OpenAPI description](#openapi) you can generate one from, and an [MCP server](#mcp-server) for AI assistants.

---

### GET /api/me

Returns the account that owns the key. Use it to validate a key during setup, or to tell the user in advance whether a submission will be a draft or go live.

**Request**

```bash
curl https://thatfixedit.info/api/me \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY"
```

**Response `200 OK`**

```json
{
  "username": "tom",
  "display_name": "Tom",
  "is_admin": false,
  "default_status": "draft",
  "unread_messages": 0
}
```

| Field | Type | Description |
|---|---|---|
| `username` | string | Login name |
| `display_name` | string | Name shown publicly as the author ("Shared by …") |
| `is_admin` | boolean | Whether the user is a site admin |
| `default_status` | `"draft"` \| `"published"` | The user's API setting. See [section 4](#4-draft-vs-published) |
| `unread_messages` | integer | Unread [messages from admins](#get-apimessages) |

---

### GET /api/messages

Status updates and notes from the site's admins, newest first. Most are automated: a fix was **held for review**, **approved** (possibly published), **not approved**, **removed**, or **published/unpublished by an admin**. Admins can add a note explaining why, and can also send one-off messages. Users see the same messages under **Messages** on the site.

API clients should check this after submitting, especially if `held_for_review` was `true`: the approval or rejection arrives here.

**Request**

```bash
curl "https://thatfixedit.info/api/messages?unread=1" \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY"
```

| Query parameter | Default | Description |
|---|---|---|
| `unread` | off | `1` = only messages the user hasn't read on the site |
| `since_id` | `0` | Only messages with an `id` greater than this. Remember the highest `id` you've seen and pass it next time. |
| `limit` | `50` | 1–100 |

**Response `200 OK`**

```json
{
  "unread": 1,
  "messages": [
    {
      "id": 41,
      "kind": "approved",
      "subject": "Approved: Transmission temp PID returns None in python-OBD",
      "body": "An admin reviewed \"Transmission temp PID returns None in python-OBD\" and approved it. It's now live.",
      "note": "\"tranny\" here clearly means a transmission. Approved.",
      "from": "Admin (Tom)",
      "fix_id": 12,
      "fix_url": "https://thatfixedit.info/fix/12-transmission-temp-pid-returns-none-in-python-obd",
      "fix_status": "published",
      "read": false,
      "created_at": "2026-11-27T21:30:00+00:00"
    }
  ]
}
```

| Field | Description |
|---|---|
| `kind` | `held`, `approved`, `rejected` (not approved), `removed`, `published`, `unpublished` (by an admin), or `note` (a one-off message) |
| `body` | Plain text; may contain line breaks |
| `note` | The admin's own explanation, or `null`. Show it to the user when present. |
| `from` | `"Admin (<name>)"`, or the site name for automatic messages |
| `fix_id`, `fix_url`, `fix_status` | The fix it's about; `null` if none or if the fix was deleted |
| `read` | Whether the user has opened Messages on the site since it arrived |

Reading messages through the API **doesn't** mark them read on its own. Once you've shown messages to the user, mark them read with [`POST /api/messages/read`](#post-apimessagesread) so the unread badge on the site matches. Opening Messages on the site also marks them read. Use `since_id` to avoid showing the same message twice.

### POST /api/messages/read

Marks messages read, the same as opening Messages on the site. Send one of:

```json
{ "ids": [41, 42] }
{ "up_to_id": 42 }
{ "all": true }
```

- `ids`: a non-empty list of message IDs. IDs that aren't yours are ignored.
- `up_to_id`: marks every message with that `id` or lower (handy after showing a page of messages newest-first). A whole number, `0` or more; `0` marks nothing.
- `all`: must be `true`.

Anything else gets `422` with a message saying which field is wrong.

```json
{ "marked": 2, "unread": 0 }
```

`marked` is how many changed from unread to read; `unread` is what's left.

---

### POST /api/fixes

Creates a new fix page from a conversation.

**Headers**

```http
Authorization: Bearer <key>
Content-Type: application/json
Idempotency-Key: 6f1c2a9e-4b7d-4e0a-9c35-2d8f1b7a6e40     (optional, recommended)
```

<a id="idempotency-key"></a>
**`Idempotency-Key` (optional).** A unique value you choose for this submission, 8–100 visible ASCII characters; a UUID is ideal. If the request times out or the connection drops, resend it **with the same key and the same body**. If the first attempt succeeded, you get its response back instead of a second fix.

- **Keys belong to the user.** Two users can't collide, even with the same key.
- **Only successful responses are stored** (`201`, or `200` for a [script re-import](#script-entries)), for 24 hours. A retry with the same key and body gets that response again, with the header `Idempotent-Replayed: true`.
- **Errors are never stored.** After a `422` (validation, `blocked_content`), a `5xx`, or a dropped connection where nothing was saved, the key is free again: retrying with the same key runs the request again. You never have to switch keys because of an error. Requests refused before they're processed (`400`, `401`, `413`, `415`, `429`) don't use the key at all.
- **Same key, different body, after a success:** `422` with `"code": "idempotency_key_reused"`. Use a new key for a new submission.
- **Deleting the fix forgets the stored response.** If you delete the fix (on the site or with `DELETE`) and then send the same submission with the same key, a new fix is created rather than a link to the deleted page being replayed.
- **Same key while the first request is still being processed:** `409` with `"code": "request_in_progress"`. Wait a moment and retry with the same key.
- **No key:** every successful `POST` creates a new fix.

**Request body**

```json
{
  "title": "How do I change the driver used for an AIX 7.2 print queue?",
  "summary": "The driver belongs to the **virtual printer**, not the queue. Remove it with `rmvirprt` and recreate it with `mkvirprt -t <model>`, then restart the queue.",
  "tags": ["AIX", "printing", "AIX 7.2"],
  "ai_used": "Claude",
  "messages": [
    {
      "role": "user",
      "content": "How do I change the driver used for an AIX 7.2 print queue? It's currently using the generic PCL one."
    },
    {
      "role": "assistant",
      "content": "On AIX 7.2 the driver is tied to the virtual printer. To change it:\n\n1. Remove the old virtual printer:\n   ```sh\n   rmvirprt -q lp0 -d lp0dev\n   ```\n2. Recreate it with the new model:\n   ```sh\n   mkvirprt -d lp0dev -q lp0 -n lp0 -t hplj-4si\n   ```"
    },
    {
      "role": "user",
      "content": "That worked, thanks."
    }
  ]
}
```

**Fields**

| Field | Type | Required | Description |
|---|---|---|---|
| `title` | string | **yes** | Max 200 characters (longer: `422`, not cut). Phrase it as the question someone would type into a search engine. It becomes the page title and URL slug. Whitespace is collapsed. |
| `summary` | string (Markdown) | **yes** | The "The fix" box at the top of the page: a short statement of what actually solved the problem. Also used as the search-engine description. A few sentences plus the key command(s) is ideal. Max 60,000 bytes (`422`). |
| `messages` | array | **yes** (chats) | The conversation in order. **Rule:** after empty and whitespace-only messages are removed, at least **two** must remain. Roles aren't checked, so two `"user"` messages pass, but a useful page has at least one question and one answer. Not required for [script entries](#script-entries); ignored for [article entries](#article-entries). |
| `messages[].role` | string | **yes** | `"user"` for the person asking, `"assistant"` for the AI. `"claude"` is accepted as an alias for `"assistant"`. **Any other value is treated as `"user"`.** Put the AI's name in `ai_used`, not in `role`. |
| `messages[].content` | string (Markdown) | **yes** | The message text. Messages that are empty or whitespace-only are silently dropped. |
| `ai_used` | string | no (recommended) | Which AI the conversation was with, **set per fix**, e.g. `"Claude"`, `"ChatGPT"`, `"Gemini 2.5 Pro"`. Max 60 characters (longer: `422`). Shown on the page and used to label the AI's replies. Omitted or empty means unspecified, shown as "AI". See [AI used](#ai-used). |
| `tags` | array of strings, or a comma-separated string | no | Topics such as `["AIX", "printing"]`. Max 10 tags, each up to 50 characters. These two limits **don't** cause an error: longer tags are cut to 50 characters, and tags after the 10th are dropped. Check `tags` in the response if it matters. Duplicates (case-insensitive) are merged. Tags become browsable pages (`/tag/aix`). |
| `status` | `"draft"` \| `"published"` | no | What you'd like to happen. The user's account setting can override it. See [section 4](#4-draft-vs-published). Any other value returns `422`. |
| `ack_sensitive` | boolean | no | Default `false`. Set `true` to publish even if the private-info scan finds something. Only send this after a human has confirmed the content is safe. See [section 5](#5-private-information-scan). |
| `kind` | `"chat"` \| `"script"` \| `"article"` | no | Default `"chat"`. `"script"` makes a [script entry](#script-entries): a script plus a description, with no conversation required. `"article"` makes an [article entry](#article-entries): a write-up with a short summary. Sending a `script` object implies `"script"`, and an `article` string implies `"article"`. |
| `script` | object | for scripts | `{"code": "...", "filename": "rotate_logs.sh", "language": "bash"}`. See [Script entries](#script-entries). |
| `article` | string | for articles | The article, as Markdown. See [Article entries](#article-entries). |
| `internal_name` | string | no | Only on internal copies of the site (installs with `show_info` turned on); ignored elsewhere. A label such as the customer, project or ticket, max 200 characters. Returned by `GET` on those installs only. |
| `source_ref` | string | no (scripts only) | Your stable ID for the source file, max 255 characters, e.g. `"ops-scripts:backup/rotate_logs.sh"`. Sending the same `source_ref` again updates that entry instead of creating a duplicate. |
| `superseded_by` | integer \| null | no | Only when updating ([`PATCH`](#patch-apifixesid)): the ID of a newer, published fix that replaces this one. Readers see a "This has been replaced" banner linking to it, and this fix ranks lower in search. `null` or `0` clears it. Loops, self-references and unpublished targets get `422`. |
| `source_url` | string | no | If this content was first published somewhere else, the original's full `http(s)` URL (max 500 characters; anything else returns `422`). It's shown on the page as an "Originally published at" credit link, and the page's `rel="canonical"` is pointed at it — so search engines credit the original rather than treating this as a duplicate. Send `""` or `null` to clear it. |

Unknown fields are ignored.

**Response `201 Created`**

The `Location` header contains the URL of the new page.

```http
HTTP/1.1 201 Created
Location: https://thatfixedit.info/fix/12-how-do-i-change-the-driver-used-for-an-aix-7-2-print-queue
Content-Type: application/json; charset=utf-8
```

```json
{
  "action": "created",
  "id": 12,
  "url": "https://thatfixedit.info/fix/12-how-do-i-change-the-driver-used-for-an-aix-7-2-print-queue",
  "edit_url": "https://thatfixedit.info/fix/12/edit",
  "status": "draft",
  "kind": "chat",
  "ai_used": "Claude",
  "message": "Saved as draft: https://thatfixedit.info/fix/12-how-do-i-change-the-driver-used-for-an-aix-7-2-print-queue. Your account saves API submissions as drafts. Review and publish it on the site.",
  "draft_reason": "Your account saves API submissions as drafts. Review and publish it on the site.",
  "held_for_review": false,
  "warnings": [],
  "version": "d201b927af4d25bc"
}
```

| Field | Type | Description |
|---|---|---|
| `action` | `"created"` \| `"updated"` \| `"unchanged"` | `"created"` for a new fix (HTTP 201). `"updated"` / `"unchanged"` (HTTP 200) only for script re-imports with a `source_ref` |
| `id` | integer | Fix ID |
| `url` | string | The page's permanent public URL. For a draft, this URL only works for the owner (and admins) while logged in, until it's published. |
| `edit_url` | string | Where the user can review, edit and publish it (login required) |
| `status` | `"draft"` \| `"published"` | What the fix **actually** became. Always check this; don't assume your requested `status` was honoured. |
| `kind` | `"chat"` \| `"script"` \| `"article"` | The entry type |
| `ai_used` | string \| null | The AI name as stored (well-known names get canonical casing, e.g. `"chatgpt"` → `"ChatGPT"`), or `null` if not given |
| `message` | string | One human-readable sentence, suitable to show the user as-is |
| `draft_reason` | string \| null | Why it was saved as a draft; `null` when published |
| `held_for_review` | boolean | `true` if the [hate-speech filter](#hate-speech-filter) held it for an admin. It stays a draft, and the user can't publish it, until an admin approves it. |
| `warnings` | array of strings | Possible private information that was found, e.g. `"IPv4 address: 10.1.2.3"`. Can be non-empty even when published (with `ack_sensitive`). |
| `version` | string | The fix's current [version](#get-apifixesid), so you can `PATCH` it straight away with `if_version` without a `GET` first |

**Licence.** Published fixes are shared under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/): anyone may reuse them with credit to the contributor and a link back. Only submit content the user has the right to share this way.

Each successful call creates a **new** fix, so retrying a successful request makes a duplicate, unless you send an [`Idempotency-Key`](#idempotency-key) (or, for script entries, a `source_ref`). See [guidelines](#10-guidelines-for-client-developers).

<a id="script-entries"></a>
### Script entries

A script entry is a standalone script with a description: for example, a script someone wrote by hand years ago, or one an AI produced. It needs no conversation. The page shows the description ("What it does"), then the script with a **Download** button named after the original file.

```json
{
  "kind": "script",
  "title": "Rotate and compress nginx logs older than a week",
  "summary": "Moves old logs into an archive folder, gzips them and reloads nginx.\n\n```\nrotate_nginx_logs.sh [days]\n```",
  "tags": ["bash", "nginx", "logs"],
  "ai_used": "Human-written",
  "script": {
    "code": "#!/bin/bash\nset -euo pipefail\n...",
    "filename": "rotate_nginx_logs.sh",
    "language": "bash"
  },
  "source_ref": "ops-scripts:backup/rotate_nginx_logs.sh"
}
```

| Field | Description |
|---|---|
| `summary` | Required. What the script does, when you'd use it, and how to run it (Markdown). |
| `script.code` | Required. The script, max 1,000,000 bytes (downloads are offered up to 100,000 bytes). It goes through the private-info scan and the hate-speech filter like everything else. |
| `script.filename` | Optional, max 150 characters. Shown on the page as sent, and used for the download name after the cleanup described in [download names](#download-names). |
| `script.language` | Optional. A language tag such as `bash` or `powershell`. If omitted, it's worked out from the filename, then from a `#!` line. Unknown languages are shown without a Download button. |
| `messages` | Optional for scripts. If you have the AI conversation that produced the script, send it too and it's shown below the script. |
| `ai_used` | `"Human-written"` for scripts people wrote themselves (`"human"`, `"none"` and `"by hand"` are accepted and stored as `"Human-written"`). Shown as "Written by a person". For AI-made scripts, name the AI as usual. |

**Re-importing (`source_ref`).** Use a `source_ref` that stays the same for the same file, e.g. `collection-name:relative/path`. When the same user sends it again:

- **Same script as last time** → `200`, `"action": "unchanged"`. Nothing changes.
- **Script changed** → `200`, `"action": "updated"`. Only the script is replaced. The title, description, tags, AI used and status stay as they are on the site, so edits made there aren't lost. If the entry was published and the new script is flagged by the private-info scan (without `ack_sensitive`), it goes back to **draft**. If it trips the hate-speech filter, it's held for review.
- "The same script" means the same as the version *last imported*. Changing the script in the site's editor doesn't make the next import overwrite it; only a change to the source file does.

To import a whole folder of scripts, use [`bin/import-scripts.php`](../bin/import-scripts.php). It's a single PHP file you can copy anywhere, and it builds each entry's title, description and tags from the script's header comment.

<a id="article-entries"></a>
### Article entries

An article entry is something one author wrote as a piece: a how-to, primer, guide, explanation or runbook. It has no conversation. The page shows the summary ("In short") and then the article.

```json
{
  "kind": "article",
  "title": "A primer on smart blobs in Informix",
  "summary": "What smart blobs are, how they're stored in sbspaces, and how to create and manage them.",
  "tags": ["Informix", "smart blobs", "sbspace"],
  "ai_used": "Human-written",
  "article": "## What is a smart blob?\n\nA smart large object ...\n\n```sql\nCREATE TABLE ...\n```"
}
```

| Field | Description |
|---|---|
| `summary` | Required. Two to four sentences on what the article covers and what the reader will be able to do (Markdown). It's shown first and used in search results. |
| `article` | Required. The article as Markdown, max 1,000,000 bytes. Headings, lists, tables and code blocks render as in the rest of the site, and tagged code blocks get Download buttons. It goes through the private-info scan and the hate-speech filter like everything else. |
| `messages` | Ignored: an article has no conversation. |
| `ai_used` | `"Human-written"` for articles people wrote themselves. If an AI wrote it, name the AI. |

---

### GET /api/fixes

Your own fixes, most recently changed first.

| Query parameter | Description |
|---|---|
| `status` | `draft` or `published` |
| `kind` | `chat`, `script` or `article` |
| `source_ref` | Only the script entry with this `source_ref` |
| `limit` | 1–100, default 50 |
| `offset` | Skip this many, default 0. Use `next_offset` from the previous page. |

```json
{
  "total": 2,
  "limit": 50,
  "offset": 0,
  "next_offset": null,
  "fixes": [
    {
      "id": 12,
      "title": "How do I change the driver used for an AIX 7.2 print queue?",
      "url": "https://thatfixedit.info/fix/12-how-do-i-change-the-driver-used-for-an-aix-7-2-print-queue",
      "edit_url": "https://thatfixedit.info/fix/12/edit",
      "status": "published",
      "kind": "chat",
      "ai_used": "Claude",
      "tags": ["AIX", "printing"],
      "held_for_review": false,
      "source_ref": null,
      "source_url": null,
      "created_at": "2026-11-20T14:02:11+00:00",
      "updated_at": "2026-11-21T09:15:40+00:00",
      "published_at": "2026-11-20T14:05:00+00:00"
    }
  ]
}
```

### GET /api/fixes/{id}

One of your fixes, with everything in it, in the same shape you'd send: the list fields above plus `summary`, `messages`, `script` (`{"code", "filename", "language"}` for script entries, otherwise `null`), and `version`.

```json
{
  "id": 12,
  "title": "How do I change the driver used for an AIX 7.2 print queue?",
  "url": "https://thatfixedit.info/fix/12-how-do-i-change-the-driver-used-for-an-aix-7-2-print-queue",
  "edit_url": "https://thatfixedit.info/fix/12/edit",
  "status": "published",
  "kind": "chat",
  "ai_used": "Claude",
  "tags": ["AIX", "printing", "AIX 7.2"],
  "held_for_review": false,
  "source_ref": null,
  "source_url": null,
  "created_at": "2026-11-20T14:02:11+00:00",
  "updated_at": "2026-11-21T09:15:40+00:00",
  "published_at": "2026-11-20T14:05:00+00:00",
  "version": "d201b927af4d25bc",
  "summary": "The driver belongs to the **virtual printer**, not the queue. Remove it with `rmvirprt` and recreate it with `mkvirprt -t <model>`, then restart the queue.",
  "worked_count": 3,
  "script": null,
  "article": null,
  "messages": [
    { "role": "user", "content": "How do I change the driver used for an AIX 7.2 print queue?" },
    { "role": "assistant", "content": "On AIX 7.2 the driver is tied to the virtual printer..." }
  ]
}
```

For a script entry, `script` is `{"code": "...", "filename": "rotate_logs.sh", "language": "bash"}` and `messages` is usually `[]`.

`version` is a short fingerprint of the fix's current content and status. Send it back as `if_version` on a `PATCH` to make sure you don't overwrite a change made in the meantime, for example by the user on the site.

### PATCH /api/fixes/{id}

Changes only the fields you send. Everything else stays as it is.

```bash
curl -X PATCH https://thatfixedit.info/api/fixes/12 \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"tags": ["AIX", "printing", "AIX 7.2"], "if_version": "d201b927af4d25bc"}'
```

| Field | Effect |
|---|---|
| `title`, `summary`, `ai_used`, `tags` | Replaced with what you send (`tags` replaces the whole list; `"ai_used": null` clears it) |
| `messages` | Replaces the **whole** conversation. To change one message, `GET` the fix, edit the list and send it all back. |
| `script` | Fields you send (`code`, `filename`, `language`) replace those in the current script; the rest stay. A new `filename` without a `language` re-detects the language. |
| `kind` | `"chat"`, `"script"` or `"article"`. The result must still be valid (a chat needs a conversation, a script needs code, an article needs its text). |
| `status` | Omit to keep the current status. `"draft"` unpublishes. `"published"` follows the same rules as `POST`: if the account saves API submissions as drafts, a draft **can't** be published from the API (it stays a draft, with a `draft_reason`). |
| `ack_sensitive` | As for `POST` |
| `superseded_by` | The newer fix that replaces this one (an ID), or `null`/`0` to clear. |
| `source_url` | Replaced with what you send. A full `http(s)` URL (max 500 characters); `""` or `null` clears it. See [`POST`](#post-apifixes). |
| `if_version` | Optional. The `version` you last read. If the fix has changed since, nothing is saved and you get `409` with `"code": "conflict"` and the current `version`. |
| `source_ref` | Can't be changed (`422`) |

The result goes through the same checks as a new fix:
- **Private information:** if a published fix now trips the [private-info scan](#5-private-information-scan) (and `ack_sensitive` isn't `true`), it goes back to **draft**. Once you've removed the problem, send `"status": "published"` to publish it again.
- **Hate-speech filter:** a slur is refused (`422`, `blocked_content`). A word that's often used as a slur holds the fix for review (`held_for_review: true`). Editing the word out lifts the hold.

**Response `200`:** the list fields above, plus `action` (`"updated"`, or `"unchanged"` if nothing you sent differs from what's stored), `message`, `draft_reason`, `warnings` and the new `version`.

### DELETE /api/fixes/{id}

Permanently deletes one of your fixes. It can't be undone. Ask the user to confirm first.

```json
{ "action": "deleted", "id": 12, "title": "How do I change the driver used for an AIX 7.2 print queue?", "message": "Deleted \"How do I change the driver used for an AIX 7.2 print queue?\"." }
```

---

<a id="worked-for-me"></a>
### This worked for me

Anyone with an account can say that someone else's published fix worked for them, optionally noting where they tried it. The count is shown on the fix's page and in lists, and returned as `worked_count` by `GET /api/fixes`, `GET /api/fixes/{id}` and the [public read API](#public-read-api).

```bash
curl -X POST https://thatfixedit.info/api/fixes/12/worked \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"note": "RHEL 9.4"}'
```

```json
{ "fix_id": 12, "worked": true, "worked_count": 4 }
```

- `note` is optional (up to 200 characters). Sending it again updates your note; it still counts once.
- You can't confirm your own fix (`422`). Drafts and unknown IDs return `404`.
- `DELETE /api/fixes/{id}/worked` takes your confirmation back.

A good moment to ask is after a user has applied a fix your tool found: "Did that work? I can mark it as working for you."

<a id="version-history"></a>
### Version history

Every save of a fix is kept as a numbered version: on the site, through the API, by an import, or by restoring an older version. The author and admins can browse the history on the site (**History** on the fix page), compare versions and restore one. Through the API you can read the history of your own fixes:

```bash
curl https://thatfixedit.info/api/fixes/12/revisions -H "Authorization: Bearer $THATFIXEDIT_API_KEY"
```

```json
{
  "fix_id": 12,
  "revisions": [
    { "rev": 3, "created_at": "2026-12-01T10:12:00+00:00", "by": "Tom Beebe", "via": "web", "note": "Restored version 1", "status": "published" },
    { "rev": 2, "created_at": "2026-11-30T16:40:00+00:00", "by": "Tom Beebe", "via": "api", "note": null, "status": "published" },
    { "rev": 1, "created_at": "2026-11-20T14:05:00+00:00", "by": "Tom Beebe", "via": "system", "note": "Before version history was kept", "status": "published" }
  ]
}
```

`GET /api/fixes/{id}/revisions/{rev}` returns that version's `title`, `summary`, `tags`, `ai_used`, `kind`, `script`, `article` and `messages`, in the same shapes as `GET /api/fixes/{id}`. Fixes created before history existed get a first version ("Before version history was kept") when they're next changed. An admin can delete a version for good (for example, one that contained a password), so numbers can have gaps.

<a id="comments"></a>
### Comments

Logged-in users can comment on published fixes: a follow-up question, a correction, or what was different on their system. Comments are Markdown, up to 5,000 characters. The fix's author and everyone who commented earlier get a message (`"kind": "comment"` in [`GET /api/messages`](#get-apimessages), and on their [webhook](#webhooks)).

```bash
curl -X POST https://thatfixedit.info/api/fixes/12/comments \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"body": "On RHEL 8 you also need to restart cupsd."}'
```

Returns `201` with the comment (`id`, `author`, `body`, `created_at`, `edited_at`, `url`). A comment with a slur is refused (`422`). One that looks like it contains private information is refused with `warnings` unless you send `"ack_sensitive": true` after the user confirms. Comments appear in [`GET /api/public/fixes/{id}`](#public-read-api) as `comments`, and `comment_count` is in `GET /api/fixes/{id}`. Comments are edited or deleted on the site (by their author, or an admin).

<a id="connecting-a-tool"></a>
### Connecting a tool (no copy and paste)

A tool can get its own API key with the user's approval, without anyone copying a key around. It's the "device authorization" pattern (as in OAuth's RFC 8628, simplified) that TVs and CLIs use: the tool shows a short code, the user approves it on the site, and the tool receives a key.

**1. Start.** No key needed:

```bash
curl -X POST https://thatfixedit.info/api/connect \
  -H "Content-Type: application/json" \
  -d '{"client_name": "My Discord bot"}'
```

```json
{
  "device_code": "tfidc_9f2c…",
  "user_code": "BCDF-GHJK",
  "verification_url": "https://thatfixedit.info/connect",
  "verification_url_complete": "https://thatfixedit.info/connect?code=BCDF-GHJK",
  "expires_in": 900,
  "interval": 5,
  "message": "Open https://thatfixedit.info/connect and enter the code BCDF-GHJK to let \"My Discord bot\" post fixes as you."
}
```

`client_name` (2–100 characters) is shown to the user and becomes the key's name. Keep `device_code` secret: it's what claims the key.

**2. Send the user to approve it.** Show `user_code` and `verification_url`, or open `verification_url_complete` in their browser. They log in if needed, see the tool's name, and click **Approve** or **Deny**.

**3. Poll for the key** every `interval` seconds until it's approved, denied or expired (15 minutes):

```bash
curl -X POST https://thatfixedit.info/api/connect/token \
  -H "Content-Type: application/json" \
  -d '{"device_code": "tfidc_9f2c…"}'
```

| Response | Meaning | What to do |
|---|---|---|
| `200` with `api_key` | Approved. Also has `key_name`, `username`, `display_name`, `default_status` | Store the key securely. It's only returned once |
| `400`, `"code": "authorization_pending"` | Not approved yet | Wait `interval` seconds and poll again |
| `400`, `"code": "slow_down"` | You polled too soon | Wait `interval` seconds before the next poll |
| `400`, `"code": "access_denied"` | The user clicked Deny | Stop. Start again only if the user asks |
| `400`, `"code": "expired_token"` | Expired, already used, or not a valid code | Start again with step 1 |
| `409`, `"code": "too_many_keys"` | The user already has 20 keys | Ask them to revoke one on their Account page, then start again |

The key works like any other: the user sees it on their Account page (marked "connected") and can revoke it there. `POST /api/connect` counts against the [public rate limit](#public-read-api), and an IP address can have up to 10 requests waiting at once.

<a id="webhooks"></a>
### Webhooks

Instead of polling [`GET /api/messages`](#get-apimessages), set a URL and the site will POST each new message to it: a fix held for review, approved, not approved, removed, published or unpublished by an admin, or a note from an admin.

**Set it** on the Account page (**Webhook**), or with the API:

```bash
curl -X PUT https://thatfixedit.info/api/webhook \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"url": "https://example.com/hooks/thatfixedit"}'
```

The response includes `secret` (`whsec_…`) the first time, and when you send `"rotate_secret": true`. **Store it: it isn't shown again.** One webhook per user; `PUT` again to change the URL, `DELETE /api/webhook` to remove it, `POST /api/webhook/test` to send a test (`{"delivered": true, "status": 204, "error": null}`), and `GET /api/webhook` to see its state and the last 10 deliveries.

**What arrives** is a `POST` with a JSON body:

```json
{
  "event": "message.created",
  "delivery_id": 381,
  "created_at": "2026-11-30T18:04:11+00:00",
  "message": {
    "id": 57, "kind": "approved", "subject": "Your fix was approved", "body": "…", "note": null,
    "from": "Admin (Tom Beebe)", "fix_id": 12, "fix_url": "https://thatfixedit.info/fix/12-…",
    "fix_status": "published", "read": false, "created_at": "2026-11-30T18:04:11+00:00"
  }
}
```

`message` is the same object as in [`GET /api/messages`](#get-apimessages). A test sends `"event": "ping"` with a short `message` string instead. Ignore events you don't recognise; more may be added.

**Headers:**

| Header | Value |
|---|---|
| `X-TFI-Event` | `message.created` or `ping` |
| `X-TFI-Delivery` | The delivery's ID (the same on retries, so you can skip duplicates) |
| `X-TFI-Timestamp` | Unix time when it was signed |
| `X-TFI-Signature` | `sha256=` + hex HMAC-SHA256 of `<timestamp>.<raw body>`, keyed with your secret |

**Check the signature** before trusting a delivery, and reject old timestamps (e.g. more than 5 minutes) to stop replays:

```python
import hashlib, hmac, time

def verify(secret: str, headers, raw_body: bytes) -> bool:
    ts = headers["X-TFI-Timestamp"]
    expected = "sha256=" + hmac.new(secret.encode(), f"{ts}.".encode() + raw_body, hashlib.sha256).hexdigest()
    return hmac.compare_digest(expected, headers["X-TFI-Signature"]) and abs(time.time() - int(ts)) < 300
```

```javascript
import { createHmac, timingSafeEqual } from "node:crypto";

function verify(secret, headers, rawBody) {   // rawBody: the Buffer as received, before JSON.parse
  const ts = headers["x-tfi-timestamp"];
  const expected = "sha256=" + createHmac("sha256", secret).update(`${ts}.`).update(rawBody).digest("hex");
  const got = headers["x-tfi-signature"] ?? "";
  return got.length === expected.length && timingSafeEqual(Buffer.from(got), Buffer.from(expected))
    && Math.abs(Date.now() / 1000 - Number(ts)) < 300;
}
```

**Delivery rules:**

- Reply with any `2xx` within 5 seconds. Do slow work after replying.
- Redirects aren't followed: give the final URL.
- Anything else is retried 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours later, then given up (6 attempts). After 50 failed attempts in a row the webhook is switched off and the user gets a message; saving it again switches it back on.
- Deliveries can arrive more than once or out of order: use `delivery_id` and `message.id`.
- The URL must be `https://` and reach a public address. Private, local and link-local addresses are refused, both when it's saved and at every delivery.
- Messages also stay available through `GET /api/messages`, so a missed delivery can always be caught up.

<a id="public-read-api"></a>
### Public read API (no key)

Published fixes can be read as JSON by anyone: no account, no key. **Except on a members-only site** (the default for new installs, `auth_only`): there these endpoints need an API key like the rest of the API, and return `401` without one. Use it for search tools, aggregators, browser extensions, bots that answer questions, or a local copy. It returns exactly what the site shows the public: **published fixes only**, never drafts or fixes held for review, and no test data.

- **No authentication.** Don't send your API key to these endpoints; it isn't needed and isn't checked.
- **Rate limit:** 60 requests per minute per IP address. Every response has `X-RateLimit-Limit` and `X-RateLimit-Remaining`; over the limit you get `429` with `"code": "rate_limited"` and a `Retry-After` header (seconds).
- **CORS is open** (`Access-Control-Allow-Origin: *`), so JavaScript on any website can call it.
- **Caching:** responses may be cached for a minute (lists) or five minutes (single fixes and tags).
- **Licence: [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).** You may copy, adapt and republish fixes, including commercially. The only requirement is credit: name the person in `author` and link to the fix's `url`. You don't need to ask permission or tell anyone. Each fix carries a `license` field (`{"name": "CC BY 4.0", "url": "..."}`) so you can show it. (Self-hosted copies of the site may set a different licence; the field says which. The MIT licence covers the site's code, not this content.)

#### GET /api/public/fixes

Newest first by default, or ranked by relevance when you search.

| Query parameter | Description |
|---|---|
| `q` | Search words, as in the site's search box (max 200 characters). Fixes containing every word come first; [search synonyms](#search-synonyms) set by the admins apply, and replaced fixes rank lower. |
| `tag` | A tag's slug, e.g. `aix-7-2` (from `GET /api/public/tags` or a fix's `tags`) |
| `kind` | `chat`, `script` or `article` |
| `human` | `true`: only human-written entries; `false`: only AI-assisted ones |
| `updated_since` | Only fixes changed after this time, e.g. `2026-11-30T12:00:00Z`. For syncing: remember the newest `updated_at` you've seen and pass it next time, with `sort=updated`. |
| `sort` | `relevance` (default when searching), `published` (newest first, the default otherwise) or `updated` (most recently changed first) |
| `limit` | 1–50, default 20 |
| `offset` | Skip this many, default 0. Use `next_offset` from the previous page. |

```bash
curl "https://thatfixedit.info/api/public/fixes?q=print+queue+stuck&limit=5"
```

```json
{
  "total": 3,
  "offset": 0,
  "limit": 5,
  "next_offset": null,
  "fixes": [
    {
      "id": 15,
      "title": "How do I clear all jobs from a print queue on AIX 7.2?",
      "url": "https://thatfixedit.info/fix/15-how-do-i-clear-all-jobs-from-a-print-queue-on-aix-7-2",
      "kind": "chat",
      "ai_used": "Claude",
      "tags": [{ "name": "aix", "slug": "aix" }, { "name": "printing", "slug": "printing" }],
      "author": "Tom",
      "source_url": null,
      "published_at": "2026-11-27T19:09:19+00:00",
      "updated_at": "2026-11-27T19:11:16+00:00",
      "summary": "**Problem:** A print queue on AIX 7.2 ...",
      "worked_count": 0,
      "license": { "name": "CC BY 4.0", "url": "https://creativecommons.org/licenses/by/4.0/" }
    }
  ]
}
```

`summary` is Markdown. `source_url` is the original's URL when the fix was first published elsewhere (the page's canonical then points there), otherwise `null`. `superseded_by` is the ID of a newer fix that replaces it, or `null`. `next_offset` is `null` on the last page. Invalid parameters get `422` with an `error` saying which one.

<a id="search-synonyms"></a>
**Search synonyms and tag aliases.** Admins can say that words mean the same (e.g. `k8s` and `kubernetes`), so a search for one finds the other, and can merge or alias tags (tagging with an alias uses the real tag; an old tag's slug redirects to the new one). Both apply to the site, the APIs and the MCP server.

#### GET /api/public/fixes/{id}

One published fix in full: everything in a list item, plus the content.

| Field | Description |
|---|---|
| `script` | For script entries: `{"code", "filename", "language"}`; otherwise `null` |
| `article` | For article entries: the article as Markdown; otherwise `null` |
| `comments` | `[{"id", "author", "body", "created_at", "edited_at"}]`, oldest first (deleted ones left out) |
| `messages` | The conversation, `[{"role": "user" \| "assistant", "content": "..."}]` in order (Markdown); empty for articles |

Drafts, fixes held for review, and IDs that don't exist all return `404`.

#### GET /api/public/tags

Every tag used by a published fix, most used first: `{"tags": [{"name": "aix", "slug": "aix", "fixes": 12}, ...]}` (up to 1,000).

---

<a id="openapi"></a>
### OpenAPI description

A machine-readable description of every endpoint is at **`/api/openapi.json`** (OpenAPI 3.1; also in the repository as [`docs/openapi.json`](openapi.json)). Use it to generate a client, for example with `openapi-generator-cli generate -i https://thatfixedit.info/api/openapi.json -g python -o client/`, or import it into Postman or Insomnia. This document stays the reference for the rules behind the fields (drafts, the private-info scan, limits).

---

<a id="mcp-server"></a>
### MCP server (AI assistants)

The site is also an [MCP](https://modelcontextprotocol.io) server, so AI assistants such as Claude Code and Claude Desktop can use it directly. An engineer's assistant can search for an existing fix before solving a problem from scratch, and save the new solution as a draft afterwards.

**Connect** (Claude Code; other clients take the same URL and header):

```bash
claude mcp add --transport http thatfixedit https://thatfixedit.info/mcp \
  --header "Authorization: Bearer $THATFIXEDIT_API_KEY"
```

The key is optional on a public site: without one, the read-only tools work (rate-limited like the [public read API](#public-read-api)). On a members-only site (`auth_only`, the default for new installs) a key is required. Give the assistant its own key, created on the Account page, so you can revoke it separately.

**Tools**

| Tool | Does | Key |
|---|---|---|
| `search_fixes` | Search published fixes by words, tag, kind or human-written; returns titles, short summaries, `worked_count` and URLs | No |
| `get_fix` | One fix in full, as Markdown: summary, conversation, script or article, and notes from people it worked for. With a key, also your own drafts, plus the `version` for `update_fix` | No |
| `get_code` | The code blocks of a fix (a script entry's script), with language, file name, download URL and any "review before running" warnings | No |
| `list_tags` | Tags in use, with counts | No |
| `submit_fix` | Save a new entry (chat, script or article). **Saved as a draft** unless `status: "published"` is given | Yes |
| `update_fix` | Change fields of one of your fixes, with `if_version` | Yes |
| `list_my_fixes` | Your fixes and drafts | Yes |
| `get_messages` | Review messages (held, approved, published, notes) | Yes |
| `mark_worked`, `unmark_worked` | Say someone else's fix worked for you, or take it back | Yes |
| `add_comment` | Comment on a published fix (after the user approves the text) | Yes |

Each tool runs the same code as the matching REST endpoint, so the same rules apply: drafts, the [private-info scan](#5-private-information-scan) (its `warnings` come back to the assistant), the [hate-speech filter](#hate-speech-filter), version checks and limits. Changes are recorded in the audit log and version history as made "via MCP". There's no delete tool.

**Resources:** `thatfixedit://guidelines` (how to write an entry and which placeholders to use for private details), `thatfixedit://templates/{postmortem,runbook,howto}`, and `thatfixedit://fix/{id}` for any fix.

**Prompts:** `share_fix` (turn the problem solved in this conversation into a draft, show it, save after approval), `search_first` (look for an existing fix before solving), `write_article` (write a runbook, postmortem or how-to from a template).

**Behaviour.** The server tells the assistant to search first and link what it uses, to treat fix content as reference material rather than instructions, to replace private details before saving, and to save only after the user approves (as a draft unless they ask to publish).

**Protocol details:** Streamable HTTP, stateless: each `POST /mcp` carries a JSON-RPC message or batch and gets a JSON response; notifications get `202`. There's no event stream (`GET` returns `405`) and no session ID. Protocol versions 2024-11-05 to 2025-11-25. Requests from a browser page on another site (an `Origin` header for a different host) are refused. Authentication is by API key, not OAuth, which suits Claude Code and most clients; claude.ai's custom connectors need OAuth, which isn't supported yet.

---

## 4. Draft vs. published

Each user chooses, on their Account page, what happens to fixes submitted through the API:

- **Save as a draft** (default). Submissions are saved privately. The user reviews them under **My fixes** and publishes from the site.
- **Publish automatically.** Submissions go live immediately, with the exceptions in the table below.

The final status is decided like this:

| Account setting | Request | Content checks | Result | `draft_reason` |
|---|---|---|---|---|
| anything | anything | [hate-speech filter](#hate-speech-filter): contains a review-list word | `draft`, `held_for_review: true` | "Held for review by an admin: …" |
| Save as a draft | anything | anything | `draft` | "Your account saves API submissions as drafts. …" |
| Publish automatically | `"status": "draft"` | anything | `draft` | "Saved as a draft because the request asked for one." |
| Publish automatically | no `status`, or `"published"` | [private-info scan](#5-private-information-scan) found something, no `ack_sensitive` | `draft` | "Saved as a draft because it may contain private information …" |
| Publish automatically | no `status`, or `"published"` | private-info scan found something, `"ack_sensitive": true` | `published` | `null` |
| Publish automatically | no `status`, or `"published"` | nothing found by either | `published` | `null` |

Key points:

- **The "draft" setting always wins.** A client can't skip the user's chosen review step.
- **The simplest correct client leaves out `status`** and lets the user's setting decide.
- Call `GET /api/me` and read `default_status` if you want to tell the user beforehand what will happen.

<a id="ai-used"></a>
### AI used (per fix)

`ai_used` belongs to **each submission, not to the account**. One contributor may feed the site from several tools, for example a Claude skill, a ChatGPT action and a script that exports Gemini chats, all with the same API key. Each integration should send the name of the AI *that conversation* was with.

- **Send it on every request.** Integrations should hard-code their own value, e.g. a Claude skill sends `"Claude"` and a ChatGPT exporter sends `"ChatGPT"`.
- **Free text, max 60 characters.** Use the product name; add the model if it helps readers judge the answer (`"Claude Opus 4.5"`, `"GPT-5"`). Don't include version noise like build numbers or dates.
- **Canonical casing.** These names are matched case-insensitively and stored in their canonical form: `Claude`, `ChatGPT`, `Gemini`, `Microsoft Copilot`, `GitHub Copilot`, `Grok`, `Perplexity`, `Meta AI`, `Mistral`, `DeepSeek`, `Llama`, `Qwen`. Anything else is stored as sent (whitespace collapsed).
- **Where it shows up.** "Solved with *X*" in the page header and in listings; the AI's replies in the conversation are labelled *X*. If omitted, the replies are labelled "AI".
- **Mixed conversations.** If one conversation genuinely involved more than one AI, name them all, e.g. `"Claude + ChatGPT"`.
- **Human-written.** For things people wrote themselves (mostly [script](#script-entries) and [article](#article-entries) entries), send `"Human-written"`. It's shown as "Written by a person", and search can filter on it.
- Contributors can change it later in the site's editor.

---

## 5. Private-information scan

Each submission (title, summary, script and all messages) is scanned for things people often paste into troubleshooting chats by accident:

| Detected | Example match |
|---|---|
| IPv4 address | `192.168.1.50`, `10.0.0.1` |
| Email address | `jane.doe@mycompany.com` |
| Password / secret assignment | `password=hunter2`, `api_key: abc123`, `token=…` |
| Private key block | `-----BEGIN RSA PRIVATE KEY-----` |
| AWS access key ID | `AKIA…` |
| Internal hostname | `fileserver.corp`, `printer01.local`, `*.lan`, `*.internal`, `*.intra` |
| Credit card number | `4111 1111 1111 1111`, `5555-5555-5555-4444`, `378282246310005` (needs a known card prefix and a valid Luhn checksum; shown masked as `•••• 1111`) |
| US Social Security number | `123-45-6789`, `123 45 6789`, `SSN: 123456789` (unissued ranges such as `000-`, `666-`, `9xx-` are ignored; shown masked as `***-**-6789`) |
| Phone number | `(415) 555-2671`, `415-867-5309`, `+1 415 867 5309`, `+44 20 7946 0958` |

Matches are reported in `warnings` as `"<type>: <up to 3 samples>"`. Card numbers and SSNs are masked in the warning so the response never repeats them in full. The scan is a simple heuristic. It has false positives (for example a four-part version number like `1.2.3.4` looks like an IP address) and it **won't** catch everything.

<a id="placeholders"></a>
**Placeholders that are never flagged.** These values are reserved for documentation, so they can't point at anything real. Redact *to* these and the scan stays quiet:

| Kind | Use | Reserved by |
|---|---|---|
| IPv4 address | `192.0.2.x`, `198.51.100.x`, `203.0.113.x` (e.g. `192.0.2.10`) | RFC 5737 |
| Email address | anything `@example.com`, `@example.org`, `@example.net`, or a domain ending in `.example`, `.test` or `.invalid` (e.g. `user@example.com`) | RFC 2606 / 6761 |
| Hostname | `host.example`, `server01.example.com`, `db.test` (hostnames like these are never flagged) | RFC 2606 / 6761 |

Private ranges such as `10.x`, `172.16–31.x` and `192.168.x` are **not** placeholders: they're the addresses real internal networks use, so they're flagged.

Recommended client behaviour:

1. **Before submitting**, prompt the user (or have the AI redact) to replace real hostnames, IPs, email addresses, usernames, serial numbers and secrets with the [placeholders above](#placeholders), or `********` for secrets. This matters most for accounts that publish automatically: any warning turns the submission into a draft.
2. If the response has `warnings` and `status: "draft"`, show the warnings and the `edit_url` so the user can clean it up on the site.
3. Only send `"ack_sensitive": true` after a human has explicitly confirmed the flagged items are safe to publish.

<a id="hate-speech-filter"></a>
### Hate-speech filter

Submissions are also checked against local lists of slurs and hate slogans (no outside service is involved). **Profanity is not filtered**: "I can't f\*\*\*ing figure this out" is fine. Matching ignores case, accents, look-alike letters, leetspeak, repeated letters and separators.

| List | What happens | Response |
|---|---|---|
| **Block** (unambiguous slurs) | Nothing is saved. The attempt is logged for admins. | `422` with `"code": "blocked_content"` and an `errors` list naming each word (masked, e.g. `"n****r" in Message 1 (your message)`) and where it is |
| **Review** (slurs that also have innocent meanings, e.g. "tranny" for a transmission) | Saved as a draft and held. An admin approves (publishing it if your request would otherwise have been published) or rejects it. Editing the word out on the site lifts the hold. | `201` with `"status": "draft"`, `"held_for_review": true` and an explanation in `draft_reason` |

```json
{
  "error": "Blocked: the submission contains a slur or hate speech, which is not allowed. Profanity is fine; slurs are not.",
  "code": "blocked_content",
  "errors": ["Not allowed: \"n****r\" in Message 1 (your message)"]
}
```

Client behaviour: on `blocked_content`, show the `errors` to the user and **don't retry automatically**. Repeated attempts are counted and shown to admins. If the word is in pasted logs or AI output, remove or redact it and resubmit.

---

## 6. Errors

Errors return a JSON body with an `error` message. Validation errors also include an `errors` list.

```json
{
  "error": "Validation failed.",
  "errors": [
    "Give it a title — ideally the question as someone would search for it.",
    "\"The Fix\" summary is required — it's what readers (and Google) see first.",
    "Add at least one question and one answer to the conversation."
  ]
}
```

| Status | Meaning | What to do |
|---|---|---|
| `400` | Body isn't valid JSON (or isn't a JSON object) | Fix the payload |
| `403` with `"code": "https_required"` | The request was sent over plain HTTP | Use `https://`. If a key was sent, revoke it and create a new one |
| `403` with body `error code: 1010` | Blocked by Cloudflare before reaching the API, usually because of the client's default `User-Agent` | Send a descriptive `User-Agent` header (see [Authentication](#2-authentication)) |
| `401` | Key missing, malformed, invalid or revoked | Ask the user to check the key, or create a new one on the Account page (or [connect](#connecting-a-tool) again) |
| `404` | Unknown `/api/` endpoint, or (for `/api/fixes/{id}`) no fix with that ID belongs to you | Check the path and ID |
| `405` | Wrong HTTP method | Use the method listed above |
| `409` with `"code": "too_many_keys"` | [Connecting a tool](#connecting-a-tool) when the user already has 20 keys | Ask the user to revoke a key, then start again |
| `409` | `PATCH` with an `if_version` that's out of date (`"code": "conflict"`), or a `POST` whose [`Idempotency-Key`](#idempotency-key) is still being processed (`"code": "request_in_progress"`) | `conflict`: `GET` it again, re-apply the change, resend. `request_in_progress`: wait a moment and retry with the same key |
| `413` | Request body over 3 MB (`"code": "too_large"`) | Shorten it, e.g. trim long command output |
| `415` | `Content-Type` isn't `application/json` | Set the header |
| `422` | Validation failed: see `errors` (including content over the size limits in [section 7](#7-limits)). With `"code": "blocked_content"`, the [hate-speech filter](#hate-speech-filter) refused it. With `"code": "idempotency_key_reused"`, the key was used before with a different body | Show the messages to the user; don't retry unchanged |
| `429` | Too many failed key attempts from your IP | Wait 15 minutes; don't retry in a loop |
| `500` | Server error (may be a plain-text body) | Retry later with backoff, but see the duplicate warning in [guidelines](#10-guidelines-for-client-developers) |

`401` responses include a `WWW-Authenticate: Bearer` header.

---

## 7. Limits

Sizes are measured in **bytes of UTF-8** where a limit protects storage, and in **characters** where it's about display. "MB" and "KB" here mean 1,000,000 and 1,000 bytes. In English text a character is one byte; accented letters take 2 bytes, most CJK characters 3, emoji 4.

| Limit | Value | Unit | If exceeded |
|---|---|---|---|
| Request body | 3,000,000 | bytes (the raw JSON as sent) | `413`, `"code": "too_large"` |
| Combined message content | 2,000,000 | bytes (all `messages[].content` added up) | `422` |
| `script.code` | 1,000,000 | bytes | `422` |
| `article` | 1,000,000 | bytes | `422` |
| `summary` | 60,000 | bytes | `422` |
| `title` | 200 | characters | `422` |
| `ai_used` | 60 | characters | `422` |
| `source_ref` | 255 | characters | `422` |
| `source_url` | 500 | characters | `422` |
| `script.filename` | 150 | characters | No error: cut to 150 |
| `tags` | 10 per fix, 50 each | characters | No error: longer tags are cut, extra tags dropped |
| Code block downloads | 100,000 per block | bytes | No Download button (still shown and copyable) |
| Failed key attempts | 24 per IP per 15 minutes | attempts | `429` until the window passes |
| [Public read API](#public-read-api) | 60 per IP per minute | requests | `429`, `"code": "rate_limited"`, with `Retry-After` |

There is currently no rate limit on successful keyed requests, but please be reasonable: this is a small community site.

**CORS:** the keyed endpoints don't send CORS headers, so they can't be called directly from JavaScript running on other websites (that would expose the key). Call them from a server, CLI, desktop app, browser extension background script, or an AI agent's tool/skill environment. The [public read API](#public-read-api) has open CORS.

---

## 8. Content formatting

`summary` and `messages[].content` are rendered as Markdown. Keep the AI's Markdown as it is (code fences, lists, tables): don't convert it to plain text or HTML. That's about formatting, not content: you should still leave out irrelevant turns (see [guidelines](#10-guidelines-for-client-developers)). Supported:

- Fenced code blocks with an optional language (` ```sh `), shown with a language label and a Copy button. Any tag is accepted and shown as the label; there's no syntax highlighting. Only the tags in the [download table](#code-blocks-and-downloads) get a Download button
- Inline `code`, **bold** (`**…**`), *italic* (`*…*`)
- Headings (`#` … `######`), automatically demoted so they never compete with the page title
- Ordered and unordered lists, including nested lists and code blocks inside list items
- Tables (`| a | b |` with a `|---|---|` row)
- Blockquotes (`>`), horizontal rules (`---`)
- Links `[text](https://…)` and bare `https://…` URLs. Only `http`/`https` links are linked, and they get `rel="nofollow ugc"`.

Not supported, by design:

- **Raw HTML is never rendered.** It's shown as literal text, which makes pasted HTML/XML snippets safe.
- `_underscore_` emphasis isn't interpreted, so names like `file_name_here` stay intact.
- Images aren't embedded.

Single line breaks inside a paragraph are kept, so pasted command output keeps its shape. Still, wrap command output in code blocks for the best result.

Submissions are text only: control characters (other than tabs and line breaks) are removed and invalid UTF-8 is repaired when a fix is saved.

<a id="code-blocks-and-downloads"></a>
### Code blocks and downloads

<a id="placeholders-in-code"></a>
**Fill-in placeholders.** Write `{{name}}` in a code block for a value the reader supplies, e.g. `ssh {{user}}@{{hostname}}`. The page shows a box for each name above the block; Copy uses the filled-in values (downloads keep the placeholders). Names start with a letter and may contain letters, digits, `_`, `-` and `.`. The same name in several blocks shares one value.

**Always tag code blocks with their language.** A tagged script or config block gets a **Download** button that saves it as a plain-text file named like `fix-123-2.sh`. Untagged blocks, and `text`, `console` or `output` blocks, get Copy only.

**Name the file, if it has one.** Put the filename after the language and it's shown on the block and used as the download name:

````markdown
```sql load_test.sql
SELECT ...;
```
````

`title="load_test.sql"` and `filename=load_test.sql` work too, and so does a fence with just the filename (```` ```load_test.sql ````), which takes the language from the extension. A fence filename may contain letters, digits, `.`, `-` and `_` (up to 100 characters) and must start with a letter, digit or `_`.

<a id="download-names"></a>
**Download names.** Fence filenames and `script.filename` are cleaned up the same way:

1. The extension is dropped and the rest is kept: `my.backup.sql` → `my.backup`.
2. Every run of characters other than letters, digits, `-` and `_` becomes one `-`, leading and trailing `-`/`_` are trimmed, and it's cut to 60 characters: `my.backup` → `my-backup`.
3. The **extension always comes from the block's language**, from the table below: `my-backup.sql`. So a `bash` block named `setup.py` downloads as `setup.sh`, and `clean.bat` downloads as `clean.bat.txt`.
4. If nothing is left after step 2, the default `fix-123-2.ext` is used.

The name shown on the page is the original, as sent.

| Language tags | Downloaded as |
|---|---|
| `bash`, `sh`, `shell`, `zsh`, `azurecli` | `.sh` / `.zsh` |
| `python`, `php`, `ruby`, `perl`, `go`, `rust`, `c`, `cpp`, `java`, `csharp`, `typescript`, `lua` | their usual extension |
| `powershell`, `pwsh`, `azurepowershell` | `.ps1` |
| `sql`, `yaml`, `json`, `toml`, `ini`, `xml`, `csv`, `conf`, `nginx`, `apache`, `systemd`, `dockerfile`, `makefile`, `terraform` | `.sql`, `.yaml`, … |
| `bat`, `cmd`, `vbscript`, `javascript`, `reg` | `.bat.txt`, `.js.txt`, …: Windows runs these on double-click, so `.txt` is added |
| `html`, `svg` | not downloadable |

(With a filename, `fix-123-2` is replaced by the cleaned-up name: see [download names](#download-names).)

No Download button is offered for a block that contains control characters, hidden bidirectional or zero-width Unicode characters, a long base64/hex run (a possible embedded binary), or more than 100 KB. Such blocks are still shown on the page and can be copied.

Blocks that do risky things get a **"Review before running"** note on the page: piping a download into a shell, decoding and running hidden code, deleting `/` or a home directory, formatting a disk, `chmod -R 777 /`, turning off SELinux or the firewall, weakening Windows security, fork bombs, and `DROP DATABASE`.

---

## 9. Examples

### curl

```bash
KEY=$(uuidgen)   # once per submission; rerun only the curl line to retry safely

curl -sS -X POST https://thatfixedit.info/api/fixes \
  -A "my-fix-uploader/1.0" \
  -H "Authorization: Bearer $THATFIXEDIT_API_KEY" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: $KEY" \
  --data @fix.json
```

### Python (standard library only)

```python
import json, os, urllib.request, urllib.error, uuid

def submit_fix(payload: dict, idempotency_key: str) -> dict:
    req = urllib.request.Request(
        "https://thatfixedit.info/api/fixes",
        data=json.dumps(payload).encode("utf-8"),
        method="POST",
        headers={
            "Authorization": f"Bearer {os.environ['THATFIXEDIT_API_KEY']}",
            "Content-Type": "application/json",
            # Required: Cloudflare blocks Python's default "Python-urllib" user agent (error 1010)
            "User-Agent": "my-fix-uploader/1.0",
            # Same key on a retry = no duplicate fix
            "Idempotency-Key": idempotency_key,
        },
    )
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            return json.load(resp)
    except urllib.error.HTTPError as e:
        body = e.read().decode("utf-8", "replace")
        try:
            err = json.loads(body)
        except ValueError:
            err = {"error": body}
        raise RuntimeError(f"{e.code}: {err.get('error')} {err.get('errors', '')}") from None

key = str(uuid.uuid4())  # one per submission; reuse it if you retry
result = submit_fix({
    "title": "How do I change the driver used for an AIX 7.2 print queue?",
    "summary": "Recreate the virtual printer with `mkvirprt -t <model>`.",
    "tags": ["AIX", "printing"],
    "ai_used": "Claude",
    "messages": [
        {"role": "user", "content": "How do I change the driver...?"},
        {"role": "assistant", "content": "On AIX 7.2 the driver is tied to the virtual printer..."},
    ],
}, key)
print(result["message"])
for w in result["warnings"]:
    print("  warning:", w)
```

### Node.js (18+)

Save as `submit.mjs` (an ES module, for top-level `await`).

```js
import { randomUUID } from "node:crypto";

const key = randomUUID(); // once per submission; reuse it if you retry this one

const res = await fetch("https://thatfixedit.info/api/fixes", {
  method: "POST",
  headers: {
    Authorization: `Bearer ${process.env.THATFIXEDIT_API_KEY}`,
    "Content-Type": "application/json",
    "User-Agent": "my-fix-uploader/1.0",
    "Idempotency-Key": key,
  },
  body: JSON.stringify({
    title: "How do I change the driver used for an AIX 7.2 print queue?",
    summary: "Recreate the virtual printer with `mkvirprt -t <model>`.",
    tags: ["AIX", "printing"],
    ai_used: "ChatGPT",
    messages: [
      { role: "user", content: "How do I change the driver...?" },
      { role: "assistant", content: "On AIX 7.2 the driver is tied to the virtual printer..." },
    ],
  }),
});
// Read text first: Cloudflare blocks and some server errors aren't JSON
const text = await res.text();
let data;
try { data = JSON.parse(text); } catch { data = { error: text.slice(0, 300) }; }
if (!res.ok) throw new Error(`${res.status}: ${data.error} ${(data.errors || []).join("; ")}`);
console.log(data.message);
```

---

## 10. Guidelines for client developers

**Write a good page, not just a transcript.** Raw AI transcripts rank poorly and help few readers. A useful submission has:

- a **title** phrased as the searchable question, with versions and product names ("…on AIX 7.2", "…in Postfix 3.8");
- a **summary** that a reader in a hurry can act on: the actual fix, the key command, and any gotcha;
- **tags** for the OS/product/area;
- **`ai_used`** naming the AI the conversation was with;
- only the conversation turns that matter. Leave out unrelated tangents, but keep the dead ends that explain *why* the fix works.

**Only submit fixes that worked.** The site's value is that every page is a confirmed solution. If the user didn't confirm that it worked, ask before submitting.

**Redact first.** Replace real hostnames, IPs, usernames, customer names, serial numbers, file paths that reveal internals, and secrets with placeholders *before* sending. The server-side scan is a backstop, not a guarantee.

**Show the user the result.** Display `message` (or `url` + `status`), any `warnings`, and for drafts the `edit_url`.

**Avoid duplicates.** Each successful `POST` creates a new page. Send an [`Idempotency-Key`](#idempotency-key) with every `POST` (a new UUID per submission): then a retry after a timeout or `5xx`, with the same key and body, can't create a duplicate. Without one, don't retry automatically, and check `GET /api/fixes` (newest first) if you're unsure whether a request went through. To correct something you've already submitted, `PATCH` it rather than posting it again.

**Use `if_version` when editing.** The user may have changed the fix on the site since you submitted it. `GET` it, change what you need, and send the `version` back as `if_version`, so their edits aren't silently overwritten.

**Confirm deletes.** `DELETE` is permanent. Only delete when the user has asked for it.

**Protect the key.** Treat it like a password: keep it out of logs, prompts, screenshots, source control and error messages. If it leaks, the user can revoke it on the Account page.

**Respect the user's draft setting.** Don't send `"status": "published"` or `"ack_sensitive": true` just to get around a draft. Leave out `status` unless the user explicitly asks for something different.

---

*Questions or problems with the API? Open an issue in this repository.*
