# SupaBird for Grav

![SupaBird](assets/supabird.png)

When you publish a blog page, this plugin saves the post to your [SupaBird](https://supabird.io) drafts, or schedules it in your SupaBird calendar if you turn that on.

SupaBird is your social media growth agent. It supports all major social media platforms.

**Requires a SupaBird account. SupaBird is a paid tool with a free trial.**

## Requirements

Grav 1.7 with the Admin plugin, or Grav 2.x with Admin 2. PHP with cURL.

## Install

With the Grav package manager (once the plugin is listed there):

```
bin/gpm install supabird
```

By hand: download the latest release, unzip it into `user/plugins` and rename the folder to `supabird`.

## Set up

1. In SupaBird, open **Profile → API & Apps** and create an API key.
2. In Grav's admin, open **Plugins → SupaBird**, paste the key and save.
3. Check the connection: `bin/plugin supabird status`.

## Settings

| Setting | Default | What it does |
| --- | --- | --- |
| API key | empty | Your SupaBird key. Empty it to disconnect. |
| When a blog page is published | Save a draft | Or schedule it in the next free slot of your SupaBird calendar (off unless you choose it). A draft is saved instead when there is no free slot or the page has a future `publish_date`. |
| Blog sections | `/blog` | Only pages below these routes. An empty list means every page. |
| Post text | `{title}` and `{url}` | `{summary}` is the page's `summary` or meta description. |
| Networks | your SupaBird default | X, LinkedIn, Threads or Bluesky (text posts). |
| Social set | empty | Only for accounts with several social sets. |

In a page's frontmatter, `supabird: false` leaves that page out, and `supabird: { text: "..." }` gives it its own post text.

## When something is sent

- A page is sent when it is **saved in the admin as published** and it was new or unpublished before.
- Each page is sent once. Editing a page that is already live sends nothing.
- If SupaBird refused it (for example a wrong key), saving the page again retries. If no answer came back, it is not sent again, so nothing is posted twice: check SupaBird.
- Files added or changed outside the admin are not detected.
- The result is written to `logs/grav.log` (the classic admin also shows it as a message). A problem with SupaBird never stops the page from saving.

## Privacy

The key is stored in `user/config/plugins/supabird.yaml` on your server and is never printed on your site. The plugin talks only to `api.supabird.io`, sending the post text (title, address and, if you use it, the summary) and your network choice. No analytics, no tracking.

[Privacy policy](https://supabird.io/privacy) · [Terms](https://supabird.io/terms) · Support: [open an issue](https://github.com/Farid18baku/grav-plugin-supabird/issues)

## Licence

MIT
