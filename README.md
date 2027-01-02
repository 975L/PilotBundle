# PilotBundle

[![GitHub](https://img.shields.io/github/license/975L/PilotBundle)](https://github.com/975L/PilotBundle/blob/main/LICENSE)
[![Packagist Version](https://img.shields.io/packagist/v/c975l/pilot-bundle)](https://packagist.org/packages/c975l/pilot-bundle)
[![PHP Version](https://img.shields.io/packagist/php-v/c975l/pilot-bundle)](https://packagist.org/packages/c975l/pilot-bundle)
[![Codacy Grade](https://app.codacy.com/project/badge/Grade/31500f477a104dcd9a9dead479f70865)](https://app.codacy.com/gh/975L/PilotBundle/dashboard)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/975L/PilotBundle/badge)](https://scorecard.dev/viewer/?uri=github.com/975L/PilotBundle)

<p align="center"><img src=".github/images/PilotBundle.svg" alt="PilotBundle"></p>

## Trello meets Notion, on steroids

**Your site keeps its own projects as cards, shared between the members of each space, with steps, deadlines and feedback, and steps a machine of yours can carry out.**

**[Bundle page](https://bundles.975l.com/en/pages/pilot-bundle) · [Tutorials](https://bundles.975l.com/en/tutoriels/pilot-bundle) · [Live demo](https://bundles.975l.com/demo/) · [Demo back-office](https://bundles.975l.com/demo/login)**

[![Watch the PilotBundle film](.github/images/showcase.jpg)](https://youtu.be/b76Z3SRX0vw)

▶ [Watch the film](https://youtu.be/b76Z3SRX0vw) · [PilotBundle's page](https://bundles.975l.com/en/pages/pilot-bundle)

> **TL;DR** — PilotBundle adds piloting pages at `/pilot`, outside the back office, where each space gathers its cards with their steps, deadlines and feedback, shared with the members you add. It rests on [CoreBundle](https://github.com/975L/CoreBundle) for the accounts, the back office and the MCP endpoint. Require the package, run the migration, import the routes and open `/pilot`.

<p align="center"><img src=".github/images/card.webp" alt="A card: its steps in groups, the machine action of each and what it spends of a credit" width="520"></p>

## What you get

- Spaces holding their cards in collections, on pages of their own at `/pilot`.
- Cards with steps, a deadline, a description and feedback with screenshots.
- Members with a role in each space, from a guest ticking the cards given to them to the owner setting the space up.
- A dashboard of late cards and coming deadlines, day by day then month by month, the steps a machine finished over the last 7 days folded under the runs under way, there and on each space's page.
- Cards and references named by their number, so that an agent reads the one it is told, and downloaded as markdown.
- Steps handed to a runner machine of yours, which runs the action and ticks the step, a human step after it to check the work when it needs one.
- Plans built from templates, and reports a machine sends shown on the pages.
- An MCP server so an AI agent works on the cards and files with its account's rights.

## Quick start

```bash
composer require c975l/pilot-bundle
```

Then follow the full [installation](#installation) section below: migration, public files, routes and security rules.

## For AI agents

- Skills: [`c975l-pilot`](skills/c975l-pilot/SKILL.md) — the model, the pages and what each role may do, the runner's protocol and the MCP tools. A coding agent reads it straight from `vendor/c975l/pilot-bundle/skills/`.
- MCP: an AI agent works with the piloting through the site's MCP endpoint (CoreBundle's `/api/mcp`), with the rights of its token's account — `pilot_spaces`, `pilot_cards`, `pilot_card`, `pilot_add_card`, `pilot_edit_card`, `pilot_add_steps`, `pilot_edit_step`, `pilot_move_line`, `pilot_delete_line`, `pilot_delete_group`, `pilot_tick_step`, `pilot_comment`, `pilot_close_card`, `pilot_relaunch_card`, `pilot_run_step`, `pilot_cancel_run`, `pilot_order_runs`, `pilot_finished_runs`, `pilot_merge_cards`, `pilot_delete_card`, `pilot_docs`, `pilot_doc`, `pilot_write_doc`, `pilot_templates`, `pilot_template`, `pilot_template_save`, `pilot_actions`, `pilot_action_offer`, `pilot_machines`, `pilot_machine_edit`, `pilot_collection_save`, `pilot_credit_outlook` and `pilot_credit_set`. See [MCP server](#mcp-server).

## Reference

> **For developers** — a `Project` is a space of `Card`s shared between `Member`s with a role, `PilotAccess` answers what an account may do in it, `CardFlow` ticks and runs the steps, `RunQueue` hands runs to a `Machine` under a lease through `/api/pilot/runner`, and `PilotMcpProvider` lets an AI agent do the same with its account's rights.

### Contents

- **Setup** — [requirements](#requirements) · [installation](#installation)
- **Using it** — [runner machines](#runner-machines) · [security of the runner API](#security-of-the-runner-api) · [MCP server](#mcp-server) · [opening the files on the computer](#opening-the-files-on-the-computer) · [configuration](#configuration) · [importing an export](#importing-an-export) · [translations](#translations) · [guided projects](#guided-projects) · [what it does not contribute](#what-this-bundle-deliberately-does-not-contribute) · [AI agent skills](#ai-agent-skills)

---

## Why PilotBundle

Add PilotBundle on top of the shared [CoreBundle](https://github.com/975L/CoreBundle) foundation when a site should hold its own projects: what is to do, by when, by whom, and what a machine can do on its own. Everything lives in the application — the spaces, their cards, their steps and their files — on pages of their own at `/pilot`, outside the back office, and a machine of yours (a workstation, a server) carries out the actions it declares, each from the step naming it, and ticks that step once done. The bundle calls no AI itself: whatever does the work, a model or a plain script, is the command a runner maps an action to.

> [!TIP]
> If this project **helps you save development time**:
>
> - [**star** it on GitHub](https://github.com/975L/PilotBundle) — helps others find it
> - [**open an issue**](https://github.com/975L/PilotBundle/issues/new) to share how you use it — genuinely useful feedback
>
> And if you'd like to support the work directly, the **Sponsor** button at the top of the GitHub page is there for that. Thank you!

---

## Features

- **Spaces** (the `Project` entity, called « Espace » on screen) with their colour, sites and place. A space gathers its cards in **collections** (the stories, the replies), each with the word for one of its cards and the template a card added to it gets, its `{variables}` filled with the card's title; its owner adds them from the + at the end of the tabs, sets them up and deletes them from the gear of their tab, the admin also in the settings. A space's page shows its open cards as tiles, a tab per collection, every card living in one (saved without any, it goes to the space's first collection, one being made for a space without any; a collection deleted hands its cards to another, its references staying in the space) (a tile dropped on another tab changes collection, dropped on the + it asks the name of a new one and goes there), the open ones on a tint of their space's colour, the done ones folded in their tab on a darker grey and the abandoned ones (closed by the cross beside the tick, without being deleted) folded under them on a pale brick, their title struck through, each fold read when it opens, each card put back to do from its tile, a card's dialog taking the tint of its tile, a tile naming its state only when it is not « to do »; every day is coloured by its nearness (purple once past, red within two weeks, orange within a month, green within two months); a deletion is asked in a dialog; a + or gear panel closes on a click beside it or on Escape; a card is added from the + of its tab by its title (Enter sends it) and an optional markdown description under it.
- **Cards**: in the backlog without a date, on the planning with one, a step when they belong to a plan.
- **Files on two floors**: the summary a human reads in five lines, the detail kept for Claude, its headings kept to the size of its text; each downloads as one markdown file and is deleted from its page by an editor of its space (the admin for a file of no space), the cards citing it staying without a reference; one that serves no more is archived from its page instead, folded under « Archived » among its space's references, the cards citing it keeping it. A file is shown in the tab of each collection ticked on its page, several at once, under their cards; one without a collection stays at the bottom of its space's page. A wide table written in its markdown, or in a card's description, scrolls on its own, the dialog keeping the width of the screen.
- **Plans** built from templates, **runs** claimed by a runner machine under a lease.
- **Runner machines**: a step is handed to a machine with one of the actions it declares; the machine runs it, sends its files (up to 100 MB each, a heavier one only named; 200 files and 500 MB per run at most, beyond answered 413), listed under the step that ran it (one left on the machine opened there in VS Code), the step ticked once done, the card's open feedback then handed back to it if need be. A machine takes only the cards of the spaces it serves, fills only their reports and writes only files of its card's space.
- **Addresses following the levels**: the dashboard at `/pilot`, a space at `/pilot/{space}`, a card on its space's page in its dialog at `/pilot/{space}#card-{id}`, the one address a browser opens (`/pilot/{space}/{id}`, read by the dialog alone, and `/pilot/card/{id}` redirecting there; the dialog opens without its backdrop while a guided project runs, its panel left usable); a space's slug never takes one of the pages' own words (`search`, `share`, `card`, `doc`, `settings`…).
- **Questions to Donovan**: the Donovan button at the top of the column, or Ctrl/Cmd+K on every piloting page, opens Donovan's panel over the right of the page, the back office's own (UiBundle's `ai-assistant.js`, imported as `@c975l/ui-bundle/ai-assistant.js`, on this shell's markup and styles, the conversation and whether it is open kept in `sessionStorage` for the tab under the account's key, `pilot_ask_key()`), whose question is posted to `pilot_ask`, answered in the JSON the back office's assistant reads (one call to the model per question sent, never on a reload); a card it cites opens on its space's page in its dialog (`PilotUrls::inSpace()`). `PilotAsk` cuts it into the stems the site search uses, reads the cards (title, description, steps, feedback) and files holding them among those the account sees, and hands the eight closest to `PilotAskClient`, on the back office's own key (`ui-ai-assistant-writer-*`, the rephrase's, its spend counted under `pilot_ask`). Nothing is indexed nor kept: a private card never reaches the site's public search nor another account's answer, and the links shown are those of the cards and files read, never one the model wrote. The button and the panel show only once that key is filled in (`pilot_ask_enabled()`).
- **Piloting pages** at `/pilot`, outside the back office on a shell of their own (the bundle's own stylesheet and SVG icons, light or dark as the system is, its script, no sidebar; nothing of Bootstrap, Font Awesome or EasyAdmin loaded), opened in their own tab from the back office's « Liens » section: the dashboard (with the search field at its top, as on each space's page where it looks through every space too, the cards holding its words, or the one whose number is typed (`1772`, `#1772` or as copied from a card), a reference found by its number too, drawn under it while typing, the dashboard left in place, a file reached through its cards and its space), the spaces, a card's page, and the settings.
- **Pages**: the dashboard (late cards, the coming days holding a card up to `pilot-horizon-days` day by day, then the later deadlines month by month), a page per space, renamed by a click on its name and coloured beside it by its owner, with its references (tiles opening in the dialog, in the tabs of their collections or, without any, at the bottom of the page, a reference of no collection only one card uses left on that card, even once that card is done), a search, and the page of a card to date it, close it, duplicate it (the copy, its steps unticked, opened in its place) or, once a step is ticked, relaunch it for a new pass, closed or not (its steps unticked and brought up to date with its template, its comments kept, its day moved to the next month, a card without a day keeping none). Each of these pages lists the spaces in a column on its left (behind a burger above the page on a phone, the layout written mobile first, a step's badges and buttons going down a line when the width runs short), with their open cards, the admin ordering them by dragging; the cards show as tiles, open in a dialog over the page (`#card-<id>` in the address), going to the card beside in the order of the page (the tiles by date, or the run list it was opened from) by its arrows at the top, the ← → keys or a swipe (the card following the finger, then sliding out as the next one slides in), without closing, where their title, markdown description, awaited answer and reference are edited in place by a click on them, their space changed from « Other space » (a phone showing no column to drop it on), their steps (with their count and progress bar, the comments counted too) ticked, edited in place by a double click and copied by a long press of the finger (text in a box growing with it, up to 1,500 characters, group, machine action and its parameters typed `name=value; name=value`, these asked only once an action is chosen) or deleted by their bin once confirmed (never while their run is under way), a group taken apart (its steps kept) or deleted with its steps once confirmed by the buttons of its heading, added or reordered by dragging on a card of its own, a step dropped in another group's list, or among the steps out of any group, taking that group (by their handle with the mouse, by a long press anywhere on the line with a finger, the handles hidden on a touch screen) (a card following a template takes its steps and their order from it alone, only comments being added to it by hand: a template saved lays its steps on its open cards, each keeping its ticks and its own steps, a step naming an action, or whose text was changed in place on the template (same place, same group), taking the title its template step now gives, filled with its values, its tick kept), their machine steps queued one after the other and run in turn (each one done ticking its step, a machine action only ever leaving by the ▶ button of the step naming it, the card offering none on its own, never by a tick or a run done, a failure leaving the others queued and the card failed until that step is run again, ticked or its result cleared by the cross beside its tag (the step left to run later), a run waiting for a person (`BLOCKED:`) leaving the card « To complete », in orange and among the waiting cards of the dashboard, rather than failed, the card read again every few seconds while one waits or works, a queued one no online machine can take saying so), each step greyed out and its ▶ disabled until the steps it waits for are ticked (its box still ticked by hand) (on a card following a template the previous one, or those its template step names in « After the steps »; on a card of its own, each step stands on its own), their number (the card's id) shown above the title and copied by a click, to tell an agent which card to read, are added on a space's page, and are dragged with the mouse to another day or to the backlog. The script comes with its `importmap.php` entry, written by `php bin/console c975l:config:check-importmap`.
- **Guided projects** (`GuidedProjectProviderInterface`): creating a space, adding a card, giving it its steps and feedback, sharing it by a link, adding a runner machine, handing a step to an AI agent, finding a card from the dashboard and asking Donovan, walked on the piloting pages — see [guided projects](#guided-projects).
- **A demo dataset** (UiBundle's `DemoFixtureProviderInterface`): three spaces, `demo-site`, `demo-catalog` and `demo-automation`, a collection each and cards showing a step ticked, a feedback, a day late and coming ones, an answer awaited and a card done, in the site's locale; the automation space shows a machine at work that never runs — its token drawn and never shown, last seen two days ago, a run already done with its report and the paths of its files, an action left to launch that only queues — no member, the demo's admin seeing every space.
- **Members**: an owner adds an account of the site to a space by its email, with a role: a guest sees and ticks the cards given to it, a contributor works on every card, an editor also launches the machines and deletes cards, an owner sets the space up and chooses its members, the form saying the same whether the email has an account or not. Every page and gesture checks it (a page the account does not see answers 404), every list shows only what it sees, and the site's admin sees and does everything. A card is given to members from its dialog.
- **Deleting a card** for good from its dialog, with its runs and the files they kept, by one button the browser asks to confirm (an editor or an owner).
- **Feedback**: a card takes feedback after its steps (a fix, an idea), added in one line from its dialog, ticked once dealt with, deleted by its bin with its screenshots; it waits for no step, stays after the steps whatever their order, shows counted on the tile while open, and is written as `## Feedback` in the card's markdown. Each feedback, and each step too, takes up to three screenshots (PNG, JPEG, WebP or GIF up to 10 MB each), pasted or dropped on the field one after the other while it is written, chosen together by its picture button (a step takes them the same way while it is added), or chosen together by the picture button of its line, the first ones kept up to three and the others refused with a message, shown small beside it and each taken off by its cross (a contributor or above, a guest only adding some); the ticked feedback the list starts with is gathered under a heading folded from the start; it is kept under `private/pilot/feedback` (declared to the offsite backup) under a 128-bit random name and served without signing in at `/pilot/share/image/<name>`, the name being the permission, so that the robot button can hand their addresses to an AI along with the feedback and the card's title and pitch (not its other feedback) (one `  ![screenshot](<address>)` line per screenshot under the feedback). A copied card takes none, and a screenshot is deleted with its line or its card. A feedback dragged by its handle, or with a finger held still on it, changes place among the others, on a card following a template too; dropped on the steps it becomes the last of them (the dialog scrolling near its edges), a finger lifted where it was copying it instead, its screenshots kept (on a card taking its steps by hand). Its « Hand to the machine » button hands the open lines to the machine at once, numbered as the `comment` of the last step's run, queued again on its step, or of another action chosen beside the button: the action does only what they ask, each line it handled is ticked when the run ends, and one it leaves open (a `FEEDBACK <n> <reason>` line of the command) keeps the reason under it. A `RESULT <url>` line of a command sets the card's result address, the page it published for instance. The bundle calls no AI itself: whatever carries the feedback out (Claude, another model, a plain script) is the command the runner's `actions.yaml` maps the action to, which only has to declare a `comment` param (`comment: '.{1,2000}'`) to take the feedback and print a `FEEDBACK <n> <reason>` line for each one it leaves; an action that only studies the feedback prints it for each line, or they would be ticked with nothing done.
- **Feedback left by the application**: `Card::syncReports()` keeps on a card one feedback per problem the application follows (`FeedbackOrigin::Health`): added when found, ticked once gone, opened again when it comes back, one ticked by hand while the problem still stands staying ticked. `Card::addReport()` leaves a visitor's words (`FeedbackOrigin::Visitor`), 20 waiting at most, withheld from machines and agents until a member who may run accepts them on the card, the one gesture agents have no tool for. A tag on the line tells the origin, and the open feedback goes to the machine all together or for one origin, by the last run's action or by another one chosen among those asking for no value, on a step named after it (a card following a checklist template keeps to its last run's action).
- **Ticked steps folded in place**: on a card, a ticked step stays in its place, struck through, and is no longer dragged; those the list (or a group) starts with, when several, gathered under a heading that folds them, ticked ones further down staying in place, folded by default and kept so when a step is ticked, a group whose steps are all ticked folded too, the order of the steps kept, on a card following a checklist template too.
- **Sharing with the AI**: each open step and feedback of a card has a robot button copying it with the card's markdown, ready to paste into a Claude session to discuss it then carry it out.
- **Export**: whoever reads a card downloads it as one markdown file (`/pilot/card/<id>.md`, the text the robot button hands over) or prints it, as a PDF through the browser's print (from its tile too, the card opened in its dialog first), the card alone without the spaces, the buttons nor the fields.
- **Source and result**: each card may carry a source link (a reply, a page) and a result link (the published page), edited and shown in its dialog and written as `- Source:` and `- Result:` in its markdown; only http(s) addresses are kept.
- **Step groups**: a template step may name a group (Book, Film…), and a step of a card of its own takes one typed on its line or in the Group field beside the one adding it, among the card's or a new one (it then joins that group's last step); the steps of one group follow each other and fold together on the card, open from the start, those out of any group coming last under a « No group » heading (in their place on a card following a checklist template), « Fold all » folding only the groups entirely ticked, and its markdown writes them under `### Group`.
- **Moving a card**: a card without a date is dragged onto another space of the column to move it there, or sent to one from « Other space » in its dialog (a card of a plan stays with it); on a space's page a dated card keeps its place; on a touch screen a tile is dragged once a finger held still on it lifts it, a finger moving at once scrolling the page.
- **Days of the steps**: an open step is given a day from its calendar icon, saved as soon as it is picked; the card then comes up on the dashboard on the nearest of them when sooner than its own day, without being dated itself, its tile naming the step.
- **Line numbers**: every step and feedback gets a number of its own in its card, kept whatever its place and never given again, shown faint left of its box and copied by a click (« Card no. 1772.12 »), for an agent to find it (`pilot_card` gives it, `pilot_tick_step`, `pilot_edit_step`, `pilot_move_line` and `pilot_delete_line` take it as `line`).
- **Tile marks and tools**: a tile laid from a template shows a lock, its result link left to its page, one whose steps are all ticked while it stays open « All done » on a greyed background; every tile carries the tools of the card's page — its day picked from the calendar and saved at once (cleared back to the backlog), a copy, its markdown and its print — then its done box, grey until it is ticked.
- **Reopened when unticked**: a done card opens again once one of its boxes is to tick, a step unticked, a step or a feedback added, or a markdown rewrite bringing one.
- **Waiting for an answer**: a card can name who it waits on (a company, a person), written in its markdown (`- Waiting on:`), shown on the card and listed on the Dashboard until the field is emptied.
- **Sheets**: a collection set to show its cards as sheets (characters, places, apps) lays them as tiles with their picture and the first line of their pitch, without steps nor state; the picture is sent, replaced or removed on the card (PNG, JPEG, WebP or GIF up to 10 MB, kept under `private/pilot/cards`, declared to the offsite backup) and shown at full size to download as a reference for an image generator.
- **Tabs**: the space's owner drags the collection tabs into a new order and renames one by a double click on its tab.
- **Step costs**: a checklist step may carry `cost: {credit, amount, guess}`, laid by its checklist template when a template step names a credit and an amount (on the settings page or through `pilot_template_save`, as an estimate, a template step without one leaving the card's own), and only a step with a cost lets its run take off that credit what it spent; the card shows it against that credit's balance, in red when it is short, and the Dashboard sums them by month against each credit's monthly budget. Above the planning, each credit with a balance and a renewal (carried forward month by month on its anniversary once past) is bordered green, orange once half the month before its renewal is past with some left to place, red in the last week or when the steps planned before it overspend it, the shortfall said in its tile; under the credits, the later cards whose steps could spend what is left, as card tiles with their steps and their cost, the card spending most of the credit renewing first ahead — up to five steps per credit, the nearest first, the steps they still wait for named once, one waiting for a step that spends more of another credit than it holds (or of one whose balance is unknown) left out.
- **Machine steps**: a checklist step may carry `action` and `params`, launched only by its ▶ button, once the steps it waits for are ticked; a run done ticks its step and launches nothing more; a card's runs are taken one at a time, the card staying open for the next step.
- **Files**: chosen or created from a card's dialog, edited on their own page (title, the summary for a human, the detail for Claude, the collections whose tab shows it).
- **Folding**: every section of a project's page, and the runs and reports of the Dashboard, folds by a click on its heading, remembered in the browser; the Dashboard's cards always show, its later months headed larger than its days.
- **Under way**: the runs held by a machine, with their progress, then those waiting in the queue in the order the machines take them, on the Dashboard and on each project's page; a run still waiting is dragged by its handle to another place of the queue, the runs of one card keeping their order of arrival, or withdrawn.
- **Reports**: a table a machine sends as a file `<key>.report.json` of a run (`{label, project, home, match, columns, rows, actions, globals}`): shown on its project's page, on the Dashboard when `home` is true, and on the projects whose sites hold the row's `match` column; each action names a machine action, its parameters as `{column}` templates, those asked before launching (`ask`) and the column that must be true for the row to offer it (`if`). A click creates a card dated today whose single step names the action and its values, queued at once.
- **Credits**: the balances of the paid services on top of the Dashboard, read from their API with each account's own key (ElevenLabs, D-ID, Expo builds by platform) every morning (`c975l:pilot:credits-refresh`, scheduled by ConfigBundle's maintenance schedule), by the Dashboard's « Refresh » and after a run that spent on them, or typed in there for a service without one, a run then taking off what it spent (a `SPENT <credit> <amount>` line of its command), or setting what the service shows is left (a `BALANCE <credit> <amount>` line, a service read in a browser for instance). The key is stored encrypted with ConfigBundle's `C975L_VAULT_KEY`; implement `CreditReaderInterface` to read one more service.
- **Spaces** made from the + of the column and set (address, sites, order, deletion) from the gear of their page, by the admin; collections made, renamed, ordered and deleted in place.
- **Settings** on the piloting pages, the admin's: plan templates (steps by hand or by a machine added and removed in place, `{variables}` asked when a plan is created, offered on the spaces chosen for each, a plan being a single card whose steps are boxes to tick), machine actions (declared by the machines, offered on the spaces chosen for each), machines (the spaces each serves, every one when none is chosen; a new one gets its token once) and credits.
- **Plans** created on a project's page from a template: closing a card opens the next one, a machine card waiting for its button.
- **Recurring actions**: the actions offered on a project show as buttons on its page, each click a new card whose single step names the action, queued at once; its run done ticks the step, the card left open to close.
- **Import** of a piloting kept elsewhere, exported as JSON documents (`c975l:pilot:import`, see [importing an export](#importing-an-export)).
- **MCP server**: an AI agent (Claude Code, Claude Desktop, any MCP client) lists the spaces and cards, reads, adds, edits, sorts, merges, closes, abandons or deletes a card, adds, ticks or runs its steps, leaves a comment and reads or writes the files through the site's MCP endpoint (c975l/core-bundle's `/api/mcp`), with the rights of the agent token's account.

## Requirements

- PHP >= 8.4, Symfony 8, Doctrine ORM 3
- [c975L/CoreBundle](https://github.com/975L/CoreBundle) — ConfigBundle and UiBundle in one package: user accounts, the back office the piloting pages link from, the encrypted secrets, the MCP endpoint

## Installation

```bash
composer require c975l/pilot-bundle
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Then install the bundle's public files (its stylesheet and icons), as for any bundle:

```bash
php bin/console assets:install
```

The migration creates the tables `pilot_project`, `pilot_member`, `pilot_card_set`, `pilot_card`, `pilot_card_assignee`, `pilot_doc`, `pilot_plan`, `pilot_plan_template`, `pilot_plan_template_project`, `pilot_run`, `pilot_machine`, `pilot_machine_project`, `pilot_action`, `pilot_action_project`, `pilot_credit` and `pilot_report`. Then import the routes and open the runner API to the machines, which present their own token, and the feedback's screenshots to the agents handed their address:

```yaml
# config/routes.yaml
c975_l_pilot:
    resource: "@c975LPilotBundle/src/Controller/"
    type:     attribute
    prefix:   /

# config/packages/security.yaml, access_control, above the catch-all rule
- { path: ^/api/pilot/runner/, roles: PUBLIC_ACCESS }
- { path: ^/pilot/share/, roles: PUBLIC_ACCESS }
# The piloting pages, after the screenshots, for any signed-in account, a remembered one included: each page then checks what its role in the space holds, the settings asking for a login typed in this session
- { path: ^/pilot, roles: IS_AUTHENTICATED_REMEMBERED }
```

## Importing an export

```bash
php bin/console c975l:pilot:import <export-folder>
```

Brings in the projects, tasks and files of a piloting kept elsewhere before, exported as JSON documents. The folder holds one sub-folder per collection of the artifact database (`settings`, `tasks`, `docs`), one JSON file per document, the character sheets left aside (make them cards of a collection of sheets). The project names come from `settings/projects.json`. Run again, the import updates what it wrote instead of duplicating it, overwriting the title, note, date, checklist and done state of every card it matches.

## Runner machines

A step of a card is carried out by a machine, never by the site:

```mermaid
flowchart TD
  A["1. A card step names an action"] --> B["2. The site queues a run<br/>with the action's key only"]
  B --> C["3. A machine declaring that key takes it"]
  C --> D["4. Its runner follows the recipe<br/>or runs the script of that key"]
  D --> E["5. The step is ticked on the card"]
```

What a machine can do lives on the machine, in its pilot home: `~/Pilot` on Linux and macOS, `C:\Users\<name>\Pilot` on Windows, moved by `$PILOT_HOME` (under a folder already backed up, for instance). It is the heart of the work of the cards: back it up and version it with git, the `.gitignore` the runner writes keeping the tokens and the work folders out (a token still in `runner.yaml` is pointed out at start: move it to `secrets.yaml` first).

```mermaid
flowchart TD
  P["~/Pilot"] --> R["recipes/<br/>one .md per action, its name the key"]
  P --> A["actions.yaml<br/>the script actions"]
  P --> C["runner.yaml<br/>sites, agent, folders to open"]
  P --> S["secrets.yaml<br/>the sites' tokens, out of git"]
  P --> W["work/<br/>one folder per card, out of git"]
```

An action that needs judgment (writing, generating an image, laying out a page, preparing a publication) is a **recipe**: a markdown file of `recipes/`, named after its key, whose front matter declares it as `actions.yaml` would and whose text is what the agent follows. The runner declares the recipes with the scripts, so the site offers only what the machine knows how to do, and still sends nothing but a key; the agent is a command of `runner.yaml` (`agent: argv`, `browser` added when a recipe sets `browser: true`), reading the prompt on its standard input: the recipe, then the card as data (title, note, date, space, who asked, parameters, its file, the feedback to handle), then the lines to answer with, the agent asked to close the browser tabs it opened before its last line. A recipe always takes the card's feedback as its `comment`, runs alone when it sets `browser: true` (unless it says `exclusive: false`), a `BLOCKED: <reason>` line ends its run waiting for what only a person can give (a decision, a file, a content to make), its card « To complete », and a `FAILED: <reason>` line fails its run with that reason, an agent ending without error when it gives up.

```markdown
---
label: Review the catalog item
help: The agent reads the item's sheet and writes what to fix
params: { item: 'item-\d+' }
browser: false
---

Review the item named by the parameter in ~/catalog/<item>, write the list of fixes in review.md and name it with a FILE line.
```

A mechanical action (an export, a build, a push) stays a script of `actions.yaml`. Since the card's title, note and feedback now reach an agent with rights on the machine, the prompt frames them as data, and the `runner.yaml.dist` grants no permission bypass: allow the agent only what its recipes need.

A runner is any program, on a workstation or a server, that polls `/api/pilot/runner/claim` with its machine's token: any language able to send HTTP and read JSON will do, and the site never sends a command, only an action key and the values of its parameters, the reference runner refusing a value of the card that would open an argument as an option or move an output. The link between an action and a runner is that key: at each call the machine declares the keys it can run, which fills the Actions screen; a card or a step names a key (picked in the step's form on the card), and the queue gives a run only to a machine that declared it, and takes one only for an action offered to the card's space (refused otherwise, whoever names it: a step, an agent, a report). The reference runner ships in `runner/` (Python 3 with `requests` and `PyYAML`): copy the folder to the machine, write in the pilot home `runner.yaml` from `runner.yaml.dist` (the sites served and the agent), `secrets.yaml` from `secrets.yaml.dist` (their tokens), `actions.yaml` from `actions.yaml.dist` and, for a first recipe, `recipes/catalog-review.md` from `catalog-review.md.dist` (an older install keeps `~/.config/pilot-runner`, or `$PILOT_RUNNER_CONFIG`, as long as it holds its `runner.yaml`), then run `pilot-runner.py --once` to try it and `pilot-runner.py --install` for a systemd user service. It is generic: its `actions.yaml` maps each key to a command (bash, Python or anything else), and its `recipes/` to texts its agent follows, `actions.yaml` and `recipes/` being read again at each round so that an action added is offered without restarting. A machine takes as many runs at once as its « Runs in parallel » setting allows (Machines screen, 1 by default, told at every claim in the `X-Pilot-Parallel` header); an action given `timeout: <seconds>` is stopped past it and fails (a recipe falling back on the `timeout` of `agent:`), each command reads the site's address, who asked for the run and the key of the credit its step spends (its cost, empty without one, so that a script picks the matching account) in `PILOT_URL`, `PILOT_REQUESTER` and `PILOT_CREDIT`; an action marked `exclusive: true` in `actions.yaml` (a driven browser, a heavy export), or a recipe with `browser: true` unless it sets `exclusive: false`, starts only on an idle machine and runs alone, the runner asking for the others alone (`only` in the claim) while runs are under way, and the site giving none of them while an exclusive one waits, so that the machine empties for it. A run under way shows the progress its command reports, or, when that lags, an estimate (« ≈ 40 % ») from the median time of the action's last runs, never past 95 %. A `FILE /absolute/path` line of a command names a file it wrote, never sent: the step shows those paths under it once its run is done, each folder once, its file names folded behind its arrow, a path ending with `/` naming a folder alone (`files` in `runs/{id}/finish`, 50 at most). With the config `pilot-open-scheme` (`pilot-open` by default), each folder and file is a `pilot-open:///path` link opening it on the computer of whoever clicks: `runner/pilot-open.py --install` declares that handler for the current user, and it opens only the paths under the folders its `runner.yaml` lists under `open:`, never a program, so each machine keeps its own layout:

```yaml
catalog-build:
  label: Build the catalog
  help: Builds the catalog and sends the report
  argv: [~/scripts/catalog-build.sh, '{item}']
  params: { item: 'item-\d+' }
  outputs: ['{workdir}/report.md']
```

```bash
php bin/console c975l:pilot:machine-add <name>
```

prints the machine's token once (only its hash is kept; running it again for the same name replaces the token); the Machines screen does the same. The runner (`runner/pilot-runner.py`) polls `POST /api/pilot/runner/claim` with `Authorization: Bearer <token>` and the actions it declares (`{"actions": {"key": {"label": "…", "params": ["…"], "card": false, "help": "…"}}}`, in the order their buttons show; `card: true` keeps an action off the project's page buttons), each recorded on the Actions screen, where the projects offering it are chosen, the claimed run carrying the card's title, note, date (`due`, `YYYY-MM-DD`, empty in the backlog), project slug, file (`doc` slug and its `docMarkdown`) and `requester` (the name of the member who asked for the run, from the name part of their identifier, empty when nobody signed in asked, a scheduled task for instance); it then reports on `runs/{id}/progress` (the reference runner from a `PROGRESS <percent> <message>` line the command prints), sends each file on `runs/{id}/output` (a `<key>.report.json` refreshes a report, a `<slug>.doc.md` writes that file and attaches it to the card) and closes with `runs/{id}/finish` (a `title` there renames the card, sent by the reference runner when the command prints a `TITLE <text>` line; a `spent` there, `{"credit-key": amount}` from `SPENT <credit> <amount>` lines, takes the amount off a credit typed in by hand, only the credit the step's cost names, a service's balance being read again by the morning refresh and the dashboard's button; a `balance` there, `{"credit-key": amount}` from a `BALANCE <credit> <amount>` line, sets that credit typed in by hand to what the service shows is left, in place of what was spent on it). A run whose machine goes silent past its 60 s lease is put back in the queue. A run stopped from the card is refused at its next heartbeat (409), and the runner stops the command with everything it started. The files are kept under `private/pilot/runs/`, declared to the offsite backup.

### Security of the runner API

The runner API is a door into the site, so its key and its lock hold as follows.

- **The key**: a machine's token is 64 hexadecimal characters drawn by `random_bytes(32)` (256 bits). Only its sha256 is stored, and it is shown once. Running `c975l:pilot:machine-add` again for the same name, or the Machines screen, replaces it; deleting the machine revokes it.
- **Carrying it**: always in the `Authorization: Bearer` header, never in a URL, which Symfony logs. The reference runner leaves aside a site whose address is plain `http://` anywhere but `127.0.0.1`, `localhost` or `::1`, since its token would cross the network readable.
- **Guessing it**: each address may present 20 unknown tokens per hour (the `c975l_pilot_runner_denied` limiter, which an application may redefine under `framework.rate_limiter`). Past that, the address gets 429, even with a right token, until the hour ends. ConfigBundle's front limiter counts these calls too. The address is the client's as Symfony reads it: behind a reverse proxy, set `framework.trusted_proxies`, else every runner shares the proxy's address and one bad client locks them all out.
- **What a stolen token allows**: what its machine does, in the spaces it serves and nothing more. It words only the actions its machine declared first (label, help, parameters), another machine declaring the same key changing nothing of them. It can take their queued runs of the actions it declares, and so read those cards' title, note and reference. On a run it holds, it can report progress, rename the card, set its result address, tick its step and leave its feedback open. It can write a report on a space it serves and a file in its card's space, take off or set a manual balance only on the credit its step's cost names, and name files that are shown under the step. Those files are opened only by `pilot-open://`, within the folders the clicking computer allows.
- **What it never allows**: signing in, reading a space the machine does not serve, reaching the settings, or running anything on another computer. The site sends only an action key and values, which a runner checks against the patterns of its own `actions.yaml`, and never a command.
- **If a token leaks**: delete the machine or give it a new token. A run it held goes back to the queue once its 60 s lease ends.

## MCP server

The piloting brings its tools to the site's MCP endpoint, `/api/mcp`, which c975l/core-bundle serves and opens (see its README, "Opening the site to AI agents"): `PilotMcpProvider`, under the `pilot` key of the agent tokens. They act with the rights of the token's account, as the piloting pages give them (`PilotAccess`): the spaces it sees, a card its role may change, a guest only on the cards given to it, the file attached to such a card read with it as on its page but no other file, files opened from contributor up as on their page; a reading token gets the reading tools only.

| Tool | Does |
| --- | --- |
| `pilot_spaces` | The spaces the account sees, with their open cards counted and their collections |
| `pilot_cards` | The cards holding the `search` words or of that number, else the open cards of a `space`, else every open card due today or late |
| `pilot_card` | A card as markdown, with its address, its links (`sourceUrl`, `resultUrl`) and the index and `number` of each step and comment, the `origin` of a comment the application left (a visitor's words withheld until accepted), a step's `group` and `due` day, the action a step names and where its last run stands |
| `pilot_add_card` | A card added to a `space`, with a `title`, an optional `note`, `due` day (`YYYY-MM-DD`) and `collection`, its checklist template laying the card's steps |
| `pilot_tick_step` | A step or a comment of a `card` ticked by its index or its number (`line`), or unticked with `done` false, a call repeated changing nothing |
| `pilot_comment` | A comment left at the end of a `card` |
| `pilot_edit_card` | Only the fields given: `title`, `note` (empty clears it), `due` (empty for the backlog), `space` (slug), `collection` (name), `doc` (slug or number of a file of its space, empty to detach it), `sourceUrl` and `resultUrl` (the http(s) links of the card, empty clears them) |
| `pilot_add_steps` | `steps` added after the card's last one, in the `group` named if any, refused on a card following a template |
| `pilot_edit_step` | Only what is given of a `step` (or the `line` numbered so) changes, a comment made a step first with `toStep`: its `text`, its `group`, its `due` day (`YYYY-MM-DD`, empty for none), the machine `action` it names (empty for none, an undeclared one refused, a step laid by the card's checklist template refused, changed on the template) and that action's `params`, replacing the step's |
| `pilot_move_line` | A `step` or comment (or the `line` numbered so) placed `before` the one of its kind numbered so, last without it, a step taking the group of the one it goes beside; on a card following a checklist template only the comments move |
| `pilot_delete_line` | A `step` or comment (or the `line` numbered so) deleted with its screenshots, as its bin does; a step laid by the card's checklist template, or whose run is under way, refused |
| `pilot_delete_group` | A `group` of steps taken apart, its steps kept out of any group, or with `steps` true deleted with its steps and their screenshots, as the buttons of its heading do; refused on a card following a checklist template, and with its steps while one of their runs is under way |
| `pilot_close_card` | A `card` marked done, abandoned with `abandoned` true (closed without being deleted), or opened again with `done` false |
| `pilot_relaunch_card` | A `card` used again and again started on a new pass: steps unticked and brought up to date with its template, comments kept, days moved to the next month (or to the current one when later); refused while a machine works on it, on a card of a plan and when no step is ticked |
| `pilot_run_step` | The machine action a `step` names queued for a machine of its space, its run then read on the step |
| `pilot_cancel_run` | A `run` of a `card` queued or under way withdrawn, the card's last without one, a machine holding it stopping at its next sign of life; the failed or waiting last run of a step still to do withdrawn too, the step left to run later |
| `pilot_order_runs` | The queue of the runs waiting for a machine, the first taken first; the `runs` given by id take, in that order, the places they held, the others keeping theirs and the runs of one card their order of arrival, none given only reading it |
| `pilot_finished_runs` | The steps a machine finished over the last 7 days (`RunRepository::FINISHED_DAYS`), of a `space` or of all, the latest first, each done, failed or blocked with its card, a run withdrawn left out |
| `pilot_merge_cards` | A `card` merged `into` another (note, steps and comments carried over), then deleted |
| `pilot_delete_card` | A `card` deleted for good with its runs and their files |
| `pilot_docs` | The files holding the `search` words, or of that number, else those of a `space`, else every file the account sees, each with its `number`, the names of its `collections` and whether it is `archived` |
| `pilot_doc` | A file named by its slug or its number, as markdown: title, summary, then detail, with the names of its `collections` |
| `pilot_write_doc` | A file added to a `space` with its `title`, or the one named by `doc` (slug or number) rewritten, only the `summary` or `detail` given changing; `collections` names those of its space whose tab shows it, replacing the ones it had, an empty list taking it out of them all; `archived` true takes it out of its space's references, false brings it back |
| `pilot_templates` | For the admin, the checklist templates, with the spaces offering them, their steps counted and their open cards |
| `pilot_template` | For the admin, a `template` (id or name) with its steps numbered from 1, as their `after` names them |
| `pilot_template_save` | For the admin, a template made (`name` and `steps`) or the one named by `template` changed in what is given only: `name`, `spaces` (slugs) and `steps` given whole in their order (`title`, `action`, `params`, `after` as step numbers, `[]` for none, `group`), checked as the settings form checks them and laid on its open cards as the settings page does |
| `pilot_actions` | For the admin, the machine actions declared, with the spaces offering them and the machines running them |
| `pilot_action_offer` | For the admin, the `spaces` offering an `action`, replacing those it had |
| `pilot_machines` | For the admin, the runner machines, with the spaces each serves, the runs it takes at once, whether it is online and the actions it declared |
| `pilot_machine_edit` | For the admin, a `machine`'s `parallel` runs and the `spaces` it serves (`[]` for every one), only what is given changing; a machine is made, and its token given, on the settings page only |
| `pilot_collection_save` | For whoever manages the `space`, a collection added (`name`) or the one named by `collection` changed: `name`, `item`, `template` (one the space offers, empty for none) and `sheets` |
| `pilot_credit_outlook` | For the admin, each credit the steps planned before its renewal leave unspent or overspend, with its tone (`fine`, `soon`, `late`), the later steps that could spend it and the steps they wait for |
| `pilot_credit_set` | For the admin, the balance of a credit typed in by hand, as read on its service's site (in a browser for a service without an API), with its next `renews` day; a credit read from its API refused |

A card is named to an agent by its number, shown on its tile and in its dialog, where a click copies it: `pilot_card` takes that id. A reference has its number too (« Reference no. 2100 »), taken from the same sequence, so that a number names a single thing and `pilot_card` reads either, its `kind` telling which; it is shown on its tile and at the top of its page, where a click copies it: `pilot_doc`, `pilot_write_doc` and `pilot_edit_card` take it as well as its slug.

The reading tools are marked read-only, the writing ones not and merging and deleting destructive, so the client asks before each write unless it was told to allow it: the confirmation is the client's, the server enforcing none. With Claude Code:

```bash
claude mcp add --transport http <site> https://<site>/api/mcp --header "Authorization: Bearer <agent token>"
```

## Opening the files on the computer

A command that prints `FILE /absolute/path` lines names the files it wrote: they are never sent to the site, the step only shows where they are once its run is done, each folder by its name (its whole path on hover) followed by its files one by one. A `LINK <url> [words]` line leaves a link under the step once its run is done (a draft post to approve, for instance), opened in a new tab and named by its words or its host (http(s) only, ten at most). At the end of its text, a step shows when and by whom it was made (`dd/mm/yyyy hh:mm - initials`): its run's files and the machine, otherwise the minute it was ticked and the initials of who ticked it (taken from the name part of their identifier). When a step it needs, directly or through others, had its run write files after its own, its files are greyed and marked « To redo », the next run replacing them. A browser opens no local path from a web page, so a small handler on each computer does it, the site knowing nothing of how that computer is laid out:

1. Keep the config `pilot-open-scheme` at `pilot-open`, its default (set to `none`, the folders and files stay plain text, an emptied field taking the default back).
2. On each computer, list under `open:` in the runner's `runner.yaml` the folders whose files may be opened (`~/Documents`, the work folders…); a path outside them, a program or a script is never opened.
3. Declare the handler for the current user: `PILOT_HOME=<pilot home> python3 runner/pilot-open.py --install` (Linux, `xdg-mime`).

A click on a folder then opens it in the file manager, on a file in its usual application, Chrome asking once to allow `pilot-open://` links.

## Configuration

| Key | Default | Use |
| --- | --- | --- |
| `pilot-horizon-days` | 7 | Days the Dashboard shows one by one, before grouping by month |
| `pilot-open-scheme` | `pilot-open` | Scheme of the links opening on the computer the files a step names, `pilot-open` with `runner/pilot-open.py`, `none` to leave the paths as text (see [Opening the files on the computer](#opening-the-files-on-the-computer)) |

## Translations

Everything the piloting pages and the settings show is in the `pilot` domain and the config keys' labels in `site_config`, both in twenty-four languages, the guided projects' spoken narrations in `pilot_narration`, in English, French and Spanish.

---

## Guided projects

The bundle contributes its guided projects in the 12000 block `GuidedProjectProviderInterface` reserves it, walked on the piloting pages themselves: their layout mounts ConfigBundle's panel (`pilot_guided_project_mount()`) and loads its script beside the bundle's. `pilot-space` opens the form of a new space, then walks its name, its address and its colour, and ends on the save button. `pilot-machine` does the same for a runner machine — its name, the runs it takes at once, the spaces it serves — the token then shown once. `pilot-template` makes a plan template — its name, the spaces it is offered on, whether it lays one checklist card, its steps — and `pilot-credits` a credit — its label, its key, its service or a balance typed in by hand, its API key — then goes back to the dashboard to read the balances again and the cards to bring forward to spend them before their renewal. These four are offered to `site-role-admin`, the settings being the admin's.

`pilot-card`, `pilot-steps`, `pilot-number`, `pilot-run`, `pilot-agent` and `pilot-search` open on the dashboard and let the user pick the space and the card they work on, never guessing it: the first adds a card from the + of a tab, the second gives a card a step (from its template on a card following one), folds its step groups and adds a feedback, the third points to a reference's number on its tile, puts a reference in the tabs of its collections, then copies a card's number to name it to an agent, and `pilot-run` launches a machine step with its ▶ then hands the card's open feedback to the machine and ends on the steps finished lately, folded under the runs under way, and `pilot-agent` hands a step to an AI agent started by the runner, which works on the card through the site's MCP endpoint, ticks what it finishes and asks on the card what it misses, and `pilot-search` types a few words in the dashboard's search field, then opens Donovan's panel to ask it a question, a step left out until the back office's AI key is filled in. They are offered to whoever opens the guided projects' page, each gesture then checking the account's role in the space.

---

## What this bundle deliberately does not contribute

ConfigBundle and UiBundle expose a long list of contribution points, and not branching one is a valid answer — it is only worth writing down:

| Point | Why not |
| --- | --- |
| Recurring deadlines (periodic cards) | the recurring actions are launched by hand for now |
| Back-office screens | the piloting pages and their settings live at `/pilot`, the back office only links there |
| Blocks | a space is worked on its own pages, not shown on the site's |
| Emails, sitemap, feeds | the piloting pages are private, `noindex`, and announce nothing |
| Content translation | a card is written in the words of those who work on it |
| Account section, data export | a member's cards belong to the space, not to the account |

---

## AI agent skills

The package ships a skill of its own, `skills/c975l-pilot/SKILL.md`, written for the coding agent of the site installing this bundle rather than for someone modifying it. Point your agent at it:

```text
vendor/c975l/pilot-bundle/skills/
```

It holds the model (spaces, cards, members and their roles, runs under a lease), the pages and the gestures each role holds, the runner's protocol and the MCP tools, and what an agent gets wrong when left to its own habits — a right checked in a template only, a card reached by a bare `find()`, a machine token in a URL — each class, route and command named as it actually is in the sources.

Nothing is installed, nothing is copied into your project: the file sits in `vendor/` like any other part of the package and follows it at each `composer update`. A user of Claude Code wanting it to load by itself symlinks it into their own skills directory:

```bash
ln -s ../../vendor/c975l/pilot-bundle/skills/c975l-pilot .claude/skills/c975l-pilot
```

`Tests\SkillsTest` keeps the file honest: every path, route, config slug, command and class member it quotes is checked against the sources, so renaming any of them fails the build rather than leaving an agent confidently wrong.

---

## License

MIT, see `LICENSE`. The icons of `public/icons/` are [Font Awesome Free](https://fontawesome.com) 6.5.1 (CC BY 4.0), each file keeping its notice.
