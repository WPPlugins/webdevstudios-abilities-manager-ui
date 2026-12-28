=== WebDevStudios Abilities Manager UI ===
Contributors: webdevstudios, pluginize, williamsba1, iticiti, studionashvegas, davewds, lepittenger
Tags: ai, mcp, security, permissions, abilities
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Control which abilities AI apps like Claude and ChatGPT can use on your site. Read only by default, no deleting, and every ability call is logged.

== Description ==

**When you connect AI to WordPress, the AI gets your permissions.**

An AI app such as Claude or ChatGPT signs in to your site as a WordPress user, and it can do whatever that user can do. Connect it as an administrator and it can publish posts, change orders, and delete content. WordPress has no screen that shows what AI is able to do on your site, and no way to limit it without changing the person's role.

WebDevStudios Abilities Manager UI (Abilities Manager UI for short) adds that control. Your plugins offer AI a list of actions, called abilities: "list orders", "create a post", "delete a product". Abilities Manager UI checks every one an AI app tries to use and blocks the ones you haven't allowed.

= Who needs this =

* You use an AI app with your WordPress site, or plan to.
* Your plugins add actions for AI, and you want to see what they are before AI uses them.
* More than one person on your team connects their own AI app.
* You manage sites for clients and need a record of what AI did.

= What you get =

**Safe from the moment you activate**

* Abilities are read only for AI by default. AI can use the ones that look things up, but not the ones that create, change, or delete anything until you allow it.
* Deleting stays off for everyone, administrators included. Turning it on for a role or a person takes a confirmation, and the change is logged.
* An action whose plugin doesn't say what it does is treated like deleting.
* When a plugin adds new actions, AI can't use them until you review them.
* Abilities Manager UI never trusts a guess. If it can only guess what an action does from its name or the WordPress permissions it needs, the action stays off until you confirm it.
* When a plugin says an action is safer than its name or the WordPress permissions it needs suggest, Abilities Manager UI goes with the stricter one until you review it.

**Control by role and by person**

* Choose the site's default for AI: Read only, Make changes, never delete (recommended), or All off.
* Give each role its own default. An Editor's AI can be allowed more than a Subscriber's.
* Screens only offer what WordPress allows. A role that can only read in WordPress, such as Subscriber, stays at Read only, and an action that needs permissions a role doesn't have isn't shown as available to that role.
* Fine-tune single actions for a role or for one person.
* Mark an existing account as an AI agent, so an AI app isn't working as a member of your team.
* Switch off one person's connection through the MCP Adapter without touching their WordPress account.

**See every action AI could take**

* The Abilities tab lists every action your plugins offer to AI, grouped by plugin, with what each one does: reads, changes, or deletes.
* A notice and a count on the menu tell you when a plugin adds something new.

**A record of what AI does**

* The Activity Log shows each ability AI called and each call Abilities Manager UI blocked: who, what, when, and why.
* Changes to the site and role defaults, and every Danger Zone switch, are recorded with the name of the admin who made them.
* Input fields named like passwords, tokens, or API keys are replaced with `[redacted]` before anything is stored.

**An emergency stop**

* Pause all AI blocks every ability for every AI app at once. People working in WordPress aren't affected.

**AI can't change its own rules**

* Only a person signed in to WordPress can open or change Abilities Manager UI. An AI app is refused, even when it is connected as an administrator.

= What Abilities Manager UI never does =

Abilities Manager UI only narrows access. It never lets anyone do more than their WordPress account already allows, and it never limits a person's own work in WordPress.

= How Abilities Manager UI tells AI from people =

Someone signed in to WordPress in their browser is a person, and Abilities Manager UI leaves their work alone. Everything else that is signed in is treated as AI.

A call counts as AI when it:

* comes through the REST API signed in any other way, such as an Application Password, OAuth, or an API key;
* comes through the MCP Adapter or another known AI connector; or
* comes from a dedicated agent account.

Role settings apply only to the AI apps of people with that role.

= What Abilities Manager UI does not cover =

Abilities Manager UI governs abilities. It does not control other REST API requests an AI app makes, such as editing a post directly with an Application Password.

Some AI connector plugins have built-in tools of their own that don't run as abilities. Abilities Manager UI can't see those. The Abilities Manager UI screen names each connector it finds on your site and tells you how much of it is covered.

An AI feature that runs inside WordPress itself, for example from an admin screen or a scheduled task, is not coming through the REST API, so Abilities Manager UI treats it as the person or the site. So is a REST API request nobody is signed in for.

= Privacy =

Abilities Manager UI does not contact any outside service and does not collect data about your site. The activity log is stored in your own database.

== Installation ==

1. Install and activate Abilities Manager UI. Abilities are read only for AI right away.
2. Open Abilities Manager UI in the admin menu and finish the short setup to choose the site's default for AI.
3. To connect AI apps, install the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin if you haven't already. AI apps sign in with an Application Password that you create in WordPress, on the user's profile.
4. Check the Abilities tab to see what your plugins offer to AI, and allow more for the roles or people who need it.

== Frequently Asked Questions ==

= I already use an AI app with my site. What changes when I activate this? =

Abilities become read only for AI. It can still use the ones that look things up, but abilities that create, change, or delete are blocked until you allow them. The AI app is told why, so it can tell you. Other REST API requests an AI app makes aren't covered: see "What Abilities Manager UI does not cover" above. Choose a different default in setup, or allow more for a role or a person under Roles & People.

= Which AI apps does it work with? =

Abilities Manager UI isn't tied to one AI app. Claude, ChatGPT, and others all reach WordPress through a connector plugin on your site, and that is what matters. With the MCP Adapter, every action is an ability, so Abilities Manager UI covers all of it. Other connectors are covered for the abilities they run, but not for their own built-in tools. The Abilities Manager UI screen shows the coverage for each connector it finds.

= Do I need the MCP Adapter? =

It is the connector Abilities Manager UI covers fully, so we recommend it. Abilities Manager UI also covers abilities called directly through the REST API, whether the app signs in with an Application Password, OAuth, or an API key.

= Does it limit what I can do in WordPress myself? =

No. Abilities Manager UI only applies to AI. Your own work in the WordPress admin is never blocked or logged.

= Can it give AI more access than the person has? =

No. Every ability call still has to pass WordPress's own permission check for that user. Abilities Manager UI runs after that check and can only turn an allowed call into a blocked one.

= Can an AI app switch Abilities Manager UI off or loosen its own rules? =

No. Abilities Manager UI's settings can only be opened and changed by a person signed in to WordPress. An AI app is refused, even with an administrator's Application Password. It is also refused when it asks WordPress to deactivate or delete Abilities Manager UI.

= What about AI tools that run commands on my server? =

Abilities Manager UI covers AI apps that connect to your site, through MCP or the REST API. An AI tool with direct access to the server, such as a coding assistant that can run WP-CLI commands or edit files, is working as the server's owner. WordPress can't tell its commands from yours, so Abilities Manager UI doesn't block or log them. Only give that access to tools you trust.

= What is the Danger Zone? =

Actions that delete things, overwrite what's there, or don't say what they do are kept in a separate Danger Zone for each role and person. Actions whose plugin marks them destructive but that only update something are labeled "Updates" rather than "Deletes", so you can tell the two apart; they're still in the Danger Zone. They're off by default. Turning one on asks you to confirm, and the change is recorded in the Activity Log.

= What happens when a plugin adds new abilities? =

They're held until you review them. A notice on the Dashboard and Plugins screens, and a count on the menu, tell you when something new shows up. Review it on the Abilities tab.

= Some actions say "Probably reads" or "Probably changes". What does that mean? =

Their plugin didn't describe them, so Abilities Manager UI guessed from the name or from the WordPress permissions they need. "Probably deletes" can also mean the plugin described an action as safer than its name or permissions suggest, so Abilities Manager UI went with the stricter one. A guess never turns anything on by itself: no default, preset, or "Set all" includes a guessed action. If you know what an action does, choose "Treat as" on the Abilities tab, or switch it on for a role or a person.

= What does the activity log record? =

Every ability call made through an AI app or by a dedicated agent, and every call Abilities Manager UI blocks: who, which ability, when, the decision and the reason, whether the ability succeeded, and a short summary of the input. Values under keys such as `password`, `token`, or `api_key` are replaced with `[redacted]`, and the summary is limited to 512 characters.

It also records changes to the site default and role defaults, Danger Zone switches, "Treat as" choices, and reviews of new abilities.

Entries older than 30 days are deleted daily, and the log keeps at most 1 million entries. Developers can change both with the `agent_guardrails_filter_log_retention_days` and `agent_guardrails_filter_log_max_rows` filters.

= Will it slow down my site? =

Visitors and people working in WordPress are not logged. AI calls are collected in memory and written to the database in batches, not one query per call.

= Does it create user accounts or passwords? =

No. Abilities Manager UI never creates or deletes WordPress users, and never creates Application Passwords. You add accounts and Application Passwords in WordPress itself, then choose in Abilities Manager UI what their AI may do. A dedicated agent is an existing account, with a role below Administrator, that you mark as used only by an AI app.

= What happens to my data if I delete the plugin? =

Deleting the plugin removes its settings and activity log. To keep them, add `define( 'AGENT_GUARDRAILS_KEEP_DATA', true );` to wp-config.php before deleting.

Dedicated agent accounts are ordinary WordPress users, so they are not deleted. Remove them under Users if you no longer need them.

= Which versions of WordPress and PHP does it need? =

WordPress 7.1 or later and PHP 8.1 or later. Abilities Manager UI relies on parts of the Abilities API that arrived in WordPress 7.1.

== Development ==

The admin screen is built with `@wordpress/scripts`. Its readable source is included in the plugin under `assets/src/admin/`, and the files in `build/` are generated from it with `npm install && npm run build`.

== Screenshots ==

1. The overview: how AI connects, the site's default for AI, and which accounts have AI apps connected.
2. Roles & People: what AI can do for each role, and for each person with an AI app.
3. A role's settings: choose its level, then fine-tune each plugin's actions.
4. The Abilities tab: new abilities stay blocked until you review them.
5. The Danger Zone: turning on an action that deletes asks you to confirm.
6. Activity Log: each ability AI called and each blocked call, with who, when, and why.
7. Setup: choose what AI can do on your site by default.

== Changelog ==

= 1.0.0 =
* Initial release.
* Abilities are read only for AI by default; deleting is off for everyone until allowed in the Danger Zone.
* Setup to choose the site's default: Read only, Make changes, never delete (recommended), or All off.
* Per-role defaults, plus per-role and per-person settings for individual actions.
* Abilities tab listing every registered ability, with new abilities held until reviewed.
* Abilities that don't describe themselves are sorted by their name and the WordPress permissions they need, never turned on by a guess. When a plugin's description is safer than those suggest, the stricter one wins.
* Roles that can only read in WordPress, such as Subscriber, are never above Read only, and the Abilities tab only lists roles that have the permissions an ability needs. Switches for actions WordPress would refuse a role or person are locked, with the reason shown.
* Activity Log of AI calls and blocked calls, plus changes to defaults and the Danger Zone.
* Abilities Manager UI's own settings can only be changed by a person signed in to WordPress, never by an AI app.
* Abilities Manager UI can only be deactivated or deleted by a person signed in to WordPress, never by an AI app.
* Emergency stop that blocks every ability for AI.
