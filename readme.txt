=== NoteSync ===
Contributors: liamculver
Tags: ai, kanban, tasks, project management, woocommerce
Requires at least: 7.0
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn meeting notes into WordPress work tickets. Track them on a kanban board and work through tasks in the editor HUD.

== Description ==

NoteSync helps WordPress teams turn unstructured meeting notes into actionable work. Paste notes on the board, let AI suggest ticket titles and tasks, assign pages or products, then track progress on a drag-and-drop kanban board.

When it is time to make changes, open a ticket from the board and work through tasks in the **editor HUD** — a floating checklist inside the block editor, Elementor, and WooCommerce product screens.

**What you get**

* **Kanban board** with drag-and-drop columns, ticket cards, and an archive
* **Default columns** on first install: Backlog, In Progress, Review, and Done (rename, add, or remove columns anytime)
* **Generate tickets from notes** — AI suggests titles, tasks, and page assignments for you to review before adding to the board
* **Manual tickets** — add tickets with a title, optional page assignment, and a task checklist
* **Editor HUD** — task checklist overlay while editing pages, posts, and products
* **Save and next** — cycle through assigned tickets in a column without returning to the board
* **WooCommerce support** — optional product field targeting (price, description, stock, and more)

**How it works**

1. Connect an AI provider under **Settings → Connectors** (OpenAI, Anthropic, or Google Gemini).
2. Open **NoteSync** in the WordPress admin.
3. Use **Generate tickets** to paste meeting notes, or **Add ticket** to create work manually.
4. Assign each ticket to a page, post, or product, then open it from the board to work through tasks.

NoteSync does not change your site automatically. Editors review every task and apply changes themselves.

= External services =

This plugin sends data to external services only when you configure them:

**WordPress AI providers (OpenAI, Anthropic, or Google Gemini)**

* What: Note text is sent to your chosen AI provider to extract website change tasks.
* When: When you generate tickets from notes, extract tasks with AI, or retry AI processing on a ticket.
* Why: To parse unstructured meeting notes into structured tasks.
* Data: Note title and body text.
* Terms: [OpenAI Terms](https://openai.com/policies/terms-of-use), [Anthropic Terms](https://www.anthropic.com/legal/consumer-terms), [Google Terms](https://policies.google.com/terms)

No data is sent to the plugin author or any vendor-operated NoteSync server. All processing runs on your WordPress site.

= Requirements =

* WordPress 7.0 or later with the WordPress AI client
* At least one AI provider connector plugin with a valid API key (required for AI features only)
* PHP 8.1 or later

== Installation ==

1. Upload the `notesync-ai-notes-to-tasks` folder to `/wp-content/plugins/` or install through the WordPress **Plugins** screen.
2. Activate **NoteSync** through the **Plugins** menu.
3. Open **NoteSync** in the admin menu — the board starts with four default columns: Backlog, In Progress, Review, and Done.
4. Go to **NoteSync → Settings** and connect an AI provider under **Settings → Connectors** to enable **Generate tickets** and other AI features.

== Frequently Asked Questions ==

= Which AI providers are supported? =

OpenAI, Anthropic, and Google Gemini through the official WordPress AI connector plugins. Install one connector, add your API key under **Settings → Connectors**, and NoteSync will use it automatically.

= Can I change the board columns? =

Yes. Rename, reorder, add, or delete columns from the board. New installs include Backlog, In Progress, Review, and Done. The board must keep at least one column.

= Does NoteSync modify my site automatically? =

No. NoteSync creates tasks and guides editors through changes in the WordPress admin. Editors review and apply each task manually.

= Is WooCommerce required? =

No. WooCommerce integration is optional and only activates when WooCommerce is installed.

= Can I use NoteSync without AI? =

Yes. You can add tickets manually, manage the board, assign pages, and use the editor HUD without connecting an AI provider. AI features such as **Generate tickets** require a connected provider.

= What data is removed when I uninstall the plugin? =

When you delete the plugin (not just deactivate), NoteSync removes its settings options and all `notesync_ticket` posts created by the plugin.

== Screenshots ==

1. NoteSync board with default columns and ticket cards
2. Generate tickets flow with AI preview
3. Editor HUD showing tasks while editing a page in WordPress

== Changelog ==

= 0.1.0 =
* Initial public release
* Kanban board with configurable columns and archive
* AI ticket and task extraction with WordPress AI
* Manual ticket creation and task checklists
* Editor HUD with Save and next
* WooCommerce product field targeting

== Upgrade Notice ==

= 0.1.0 =
Initial release.
