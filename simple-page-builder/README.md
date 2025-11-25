# Simple Page Builder (WebOps Take-Home Plugin)

A WordPress plugin that exposes a secure REST API to create pages programmatically.  
Features include API key management, rate limiting, logging, webhooks, and optional JWT authentication.

---

## Features

- **API Keys**
  - Create API keys + secrets in the WordPress admin
  - Optional expiry date per key
  - Per-key request counters and last used timestamps
  - Per-key rate limiting (requests/hour)

- **Authentication**
  - API key/secret via headers:
    - `X-SPB-API-KEY`
    - `X-SPB-API-SECRET`
  - Optional JWT support:
    - `POST /wp-json/pagebuilder/v1/token` → returns a signed JWT
    - `Authorization: Bearer <token>` for subsequent requests

- **Page Creation API**
  - `POST /wp-json/pagebuilder/v1/create-pages`
  - Accepts a `pages` array with:
    - `title` (required)
    - `content` (HTML)
    - `slug`
    - `status` (e.g. `publish`, `draft`)

- **Admin Interface (Menu: “Page Builder”)**
  1. **API Keys** tab
     - Create new keys with optional expiry
     - View existing keys:
       - ID, Name, Status, Created At, Expires At, Last Used, Request Count
     - Revoke keys
  2. **Activity Log** tab
     - View latest log entries
     - Filter by status (success/error), key, and date range
     - Export logs as CSV
  3. **Created Pages** tab
     - Shows pages created via the API
     - Columns: Created At, Created By (API key name), Page ID, Title, View link
  4. **Settings** tab
     - Enable/disable API globally
     - Rate limit (requests per hour per key)
     - Default key expiry (days)
     - Webhook URL + secret
     - JWT secret + expiry (minutes)
  5. **API Docs** tab
     - Shows endpoints and example cURL usage

- **Webhook Support**
  - Triggered after pages are created
  - Sends JSON payload with:
    - `event: "pages.created"`
    - `request_id`
    - `api_key_id`
    - `total_pages`
    - `pages` array (id, title, slug, url)
  - Uses `wp_remote_post()` with:
    - 10 second timeout
    - Up to 3 attempts (exponential backoff)
  - Logs each webhook delivery (success/failure)

- **Webhook Security**
  - Optional secret configured in Settings
  - HMAC-SHA256 signature of raw request body
  - Header: `X-Webhook-Signature: <hex_digest>`

---

## Requirements

- WordPress 6.0+
- PHP 7.4+ (or higher)
- REST API enabled

---

## Installation

1. Clone or copy this plugin into your WordPress installation:

   ```text
   wp-content/plugins/simple-page-builder/
     simple-page-builder.php
     README.md
     postman_collection.json (optional)
