# Changelog

## v1.31.1

Links of a card through the MCP

- `pilot_edit_card` writes the source and result links of a card, `pilot_card` gives them (02/01/2027)

## v1.31.0

Interface in twelve more languages

- Interface in Greek, Romanian, Czech, Slovak, Hungarian, Bulgarian, Croatian, Slovenian, Estonian, Latvian, Lithuanian and Icelandic, the spoken narrations staying in English, French and Spanish (01/01/2027)
- English screens and guided projects: quotation marks as English writes them (01/01/2027)
- German, Swedish and Finnish: a card's reference named as such, no longer as an article number (01/01/2027)
- Italian and Portuguese: count of the done steps agreed with its noun (01/01/2027)

## v1.30.2

CI actions up to date

- CI actions bumped: setup-php 2.41.0, codeql-action v4.39.7 (01/01/2027)

## v1.30.1

Ticked steps folded on a card following a template

- Ticked steps a card following a checklist template starts with folded, as on any other card (31/12/2026)

## v1.30.0

Interface in Danish and Polish

- Interface in Danish and Polish, the spoken narrations staying in English, French and Spanish (31/12/2026)

## v1.29.0

Interface in seven more languages

- Interface in Italian, German, Portuguese, Dutch, Swedish, Norwegian and Finnish, the spoken narrations staying in English, French and Spanish (31/12/2026)
- French: formal address throughout (31/12/2026)
- Dashboard: month headings in the standalone form of each language (31/12/2026)
- Card: day a step was made written in the short format of each language (31/12/2026)

## v1.28.1

Values of a card checked by the runner

- Runner: values coming from a card checked before being used by an action (30/12/2026)
- Runner: title of a card taken literally in the name of an output (30/12/2026)
- Screenshots of a card: taken off by a contributor or above, no longer by a guest (30/12/2026)
- License header on every source file (30/12/2026)
- Comments: shortened, one line each, in English (30/12/2026)

## v1.28.0

References shown in the tabs of their collections

- Collections of a reference ticked on its page, none, one or several, its tile shown under the cards of each tab (29/12/2026)
- References without a collection kept at the bottom of the space's page (29/12/2026)
- `collections` given by `pilot_docs` and `pilot_doc`, and written by `pilot_write_doc` (29/12/2026)
- Guided project on numbers: step putting a reference in its collections, no element of a hidden tab outlined (29/12/2026)
- New table `pilot_doc_card_set`, see UPGRADE.md (29/12/2026)

## v1.27.0

Relaunch a card used again and again for a new pass

- « Relaunch » button on a card's page and `pilot_relaunch_card` MCP tool: steps unticked and brought up to date with the template, comments kept, days moved to the next month (28/12/2026)
- Steps out of any group shown after the groups, under a « No group » heading folding as theirs (28/12/2026)
- Steps out of any group kept in their place, under the same heading, on a card following a checklist template (28/12/2026)

## v1.26.3

CI no longer failing on an outage of Codacy

- CI: upload of the coverage to Codacy no longer blocking (26/12/2026)

## v1.26.2

Search field on each space's page

- Search field on each space's page, looking through every space as the dashboard's does (25/12/2026)
- Collections of a space's page refusing a tile of another space, found by the search there (25/12/2026)
- Tile dragged from the search's results replacing the one already shown, not doubling it (25/12/2026)

## v1.26.1

Choose the action the comments go to on a card already run

- Action chosen when handing the comments to a machine on a card already run, the last one selected (25/12/2026)
- Step named after the action used again by the next hand-over instead of a new one each time (25/12/2026)

## v1.26.0

One sequence of numbers for the cards and the references

- [BC-Break] One sequence of numbers for the cards and the references, given by `NumberGenerator` and kept in the table `pilot_number` (see UPGRADE.md) (25/12/2026)
- MCP tool `pilot_card` reading a reference by its number too, its `kind` telling which it is (25/12/2026)
- Reference found by its number from the dashboard's search, `pilot_docs` and `/pilot/card/{number}` (25/12/2026)

## v1.25.0

Comments an application leaves on a card, tagged with their origin

- Origin of a comment left by the application, `FeedbackOrigin` (health check or visitor), shown as a tag on its line and given by the MCP tool `pilot_card` (25/12/2026)
- `Card::syncReports()` keeping one comment per problem of an application: added, ticked once the problem is gone, opened again when it comes back (25/12/2026)
- `Card::addReport()` leaving a visitor's words, 20 waiting at most, withheld from machines and agents until a member accepts them on the card (25/12/2026)
- Open comments handed to a machine all together or those of one origin (25/12/2026)
- Open comments handed to an action chosen on a card no machine ran yet (25/12/2026)

## v1.24.14

Comments moved by dragging and screenshots joined to a new step

- Comments of a card reordered by dragging them by their handle, or by a long press of a finger, on a card following a template too (25/12/2026)
- Screenshots pasted, dropped or chosen in the form adding a step, as in the one adding a comment (25/12/2026)
- MCP tool `pilot_move_line` moving a step or a comment (25/12/2026)
- Contact address of the 975L Community author given in `composer.json` (25/12/2026)

## v1.24.13

Recipe kept when its label or help is too long

- Reference runner cutting a label or a help over the length the site keeps, instead of leaving the recipe aside (24/12/2026)
- Step waiting for a machine telling that none online runs its action (24/12/2026)

## v1.24.12

Under development warning and Composer stability settings removed

- Removed the README's "bundle under development" warning (21/12/2026)
- Removed `minimum-stability: dev` and `prefer-stable` from `composer.json`, every dependency resolving to a stable release (21/12/2026)

## v1.24.11

Demo card with grouped steps, actions and a credit, shown in the README

- Demo automation space holding a card whose steps are gathered in groups, five of them leading to a machine action and two spending a nearly used up credit (21/12/2026)
- README showing a card opened (21/12/2026)

## v1.24.10

Slogan added to the README

- Added the "Trello meets Notion, on steroids" slogan to the README (21/12/2026)

## v1.24.9

Guided projects moved onto CoreBundle's base

- Moved the guided projects onto CoreBundle's `AbstractGuidedProjectProvider` (19/12/2026)
- Required `c975l/core-bundle` ^1.123 (19/12/2026)

## v1.24.8

Runner programs started by their absolute path, its long functions split

- Runner and opening handler starting their programs by their absolute path, a tool missing on the computer skipped or reported instead of a traceback (18/12/2026)
- Runner's run, command following and claim split into shorter functions (18/12/2026)

## v1.24.7

Step dragged into another group of its card

- Step dragged from one list of a card to another, taking the group of the list it is dropped in (17/12/2026)

## v1.24.6

Fewer queries on the dashboard and the settings

- Dashboard reading each dated card's plan, template and collection with it (17/12/2026)
- Settings lists reading each row's spaces with it (17/12/2026)

## v1.24.5

Step changed in place on a template kept on its cards with its tick

- A checklist template step whose text was changed in place, in the same group, retitled on its open cards with its tick instead of laid a second time (15/12/2026)
- A step added to a checklist template filled with the {variables} its cards' steps already gave in their text, rather than with the card's title (15/12/2026)

## v1.24.4

Cards found by their number, a reference in the demo's first space

- Card found by its number in the dashboard's search and by `pilot_cards`, typed alone, after a `#` or as copied from a card (14/12/2026)
- Demo space holding a reference common to its cards (13/12/2026)

## v1.24.3

EasyAdmin 5.11 required

- `easycorp/easyadmin-bundle` ^5.11 required (12/12/2026)

## v1.24.2

Several screenshots chosen together on a step

- Several screenshots chosen together by the picture button of a step or a comment, the first ones kept up to three and the others refused with a message (09/12/2026)

## v1.24.1

Folds of a card kept while a run works

- A card read again while a run works keeping its groups and folds opened or closed by hand (08/12/2026)

## v1.24.0

Cost of a step set on its checklist template, laid on its cards

- A checklist template's step naming a credit and the amount it spends, on the settings page and through `pilot_template_save`, laid on its cards as an estimate so their run takes off that credit what it spent (08/12/2026)

## v1.23.0

Balance read by a run set on its credit, refresh confirmed by a flash

- A flash saying the credit balances are up to date once the dashboard's button read them all (08/12/2026)
- Runner `BALANCE <credit> <amount>` line setting a balance typed in by hand to what the service shows is left, in place of what the run spent on it (08/12/2026)

## v1.22.0

References archived, wide tables of a reference kept in the dialog

- A reference archived from its page or by `pilot_write_doc`, folded under « Archived » among its space's references, its cards keeping it (07/12/2026)
- `pilot_docs` says whether a file is archived (07/12/2026)
- A wide table of a reference's or a card's markdown scrolling on its own, the dialog keeping the width of the screen (07/12/2026)
- Added the `box-archive` icon (07/12/2026)
- Added a step to the guided project of the numbers, archiving a reference (07/12/2026)

## v1.21.1

A card waiting for a person labelled « À compléter »

- Card waiting for a person and run refused by the machine labelled « À compléter » (05/12/2026)

## v1.21.0

A card waiting for a person rather than failed, a step's failure cleared

- Runner `BLOCKED: <reason>` line ending a run waiting for a person, its card in the new `Waiting` state, shown in orange and among the waiting cards (05/12/2026)
- Failed or waiting result of a step still to do cleared by a cross beside its tag and by `pilot_cancel_run`, the step left to run later (05/12/2026)
- Failed card labelled « En échec » and a run refused by the machine « Attend une intervention » (05/12/2026)

## v1.20.4

A step naming an action renamed with its template

- A card step naming an action taking the title its template now gives when the template is saved, filled with its own values first (05/12/2026)

## v1.20.3

No step added by hand to a card following a template

- Card following a checklist template refusing any step added outside it, whatever the way, comments still added (05/12/2026)
- A step a card holds twice from its template losing its untouched copy when the template is saved again (05/12/2026)

## v1.20.2

Rector and PHPStan no longer pinned

- Rector and PHPStan no longer pinned, the CI installing Rector in its latest release again (05/12/2026)

## v1.20.1

Quality tools updated, steps of one action told by their values

- Quality tools updated to PHPStan 2.4.0 and Rector 2.9.3 (04/12/2026)
- A step known by its action and the values it gives it, so that one action run on several sites lays and waits right (04/12/2026)

## v1.20.0

MCP card added in a collection, laid with its template

- Rector and PHPStan pinned in require-dev to the versions checked on every c975L bundle, Rector no longer installed by the CI (04/12/2026)
- pilot_add_card takes a collection, its checklist template laying the card's steps as the page does (04/12/2026)

## v1.19.2

OpenSSF Scorecard, cards with every step ticked greyed

- OpenSSF Scorecard run weekly, its badge in the README (04/12/2026)
- A card with every step ticked greyed like a done one, on its tile and in the dialog (04/12/2026)

## v1.19.1

CI actions bumped, Dependabot grouped in one pull request

- CI actions bumped: checkout v7.0.1, setup-php 2.40.0, setup-python v7.1.0 (04/12/2026)
- Dependabot groups the action updates in one monthly pull request (04/12/2026)

## v1.19.0

Cards abandoned without being deleted, the dialog on the card's tint

- `CardStatus::Abandoned`, a card closed by the cross beside its tick without being deleted, through the `abandon` gesture and `CardFlow::abandon()` (03/12/2026)
- The abandoned cards of a tab folded under the done ones, on a pale brick background, their title struck through (03/12/2026)
- [BC-Break] `CardRepository::findDone()` and `countDone()` replaced by `findClosed()` and `countClosed()` taking the state, `pilot_project_done` taking it in its path (03/12/2026)
- `pilot_close_card` abandons a card with `abandoned` true (03/12/2026)
- A card's dialog on the tint of its tile: its space's colour while open, grey once done, pale brick once abandoned (03/12/2026)
- Added a step on closing a card to the guided project of the cards (03/12/2026)

## v1.18.0

Long press in the dialog, groups of steps removed, steps independent

- A step of a card taking its steps by hand no longer waits for the step before, only for the steps its `after` names (03/12/2026)
- A group of steps taken apart or deleted with its steps by the buttons of its heading, the `groupdelete` gesture, through `Card::removeStepGroup()` (03/12/2026)
- `pilot_delete_group` MCP tool taking a group of steps apart or deleting it with its steps, through `CardRemoval::removeGroup()` (03/12/2026)
- A line copied by a long press and a comment dragged onto the steps in a card's dialog, its page's wrapper and controllers kept there (03/12/2026)
- A step dragged by a long press anywhere on its line at the finger, as a comment is (03/12/2026)
- The drag handles of steps and comments hidden on a touch screen (03/12/2026)
- Added a step on groups to the guided project of the steps (03/12/2026)
- Added `SECURITY.md`, vulnerabilities reported privately through GitHub (03/12/2026)
- CI actions pinned by SHA, kept up to date by Dependabot (03/12/2026)

## v1.17.1

Card arrows follow the order of the page, by date

- The arrows of an open card step from the place it was opened at, through the tiles only, or through the run list it was opened from (01/12/2026)

## v1.17.0

Steps finished over the last 7 days folded on the dashboard and spaces

- Steps a machine finished over the last 7 days folded under the runs under way, on the dashboard and on each space's page, each linking to its card (01/12/2026)
- `RunRepository::findFinished()` listing the runs done, failed or blocked since `RunRepository::FINISHED_DAYS` (01/12/2026)
- `pilot_finished_runs` MCP tool reading the steps finished lately, of a space or of all (01/12/2026)
- The run guided project ending on the steps finished lately (01/12/2026)

## v1.16.0

Red bin on touch screens, agent deletes lines, steps sorted in place

- The bin of a step or a comment in full red on a touch screen, pale only under a pointer (30/11/2026)
- `pilot_delete_line` MCP tool deleting a step or a comment with its screenshots (30/11/2026)
- `CardRemoval::removeLine()` removing a line and the screenshots it held (30/11/2026)
- Steps ordered in a card's dialog read the card again there, the dialog no longer closed by a page reload (30/11/2026)

## v1.15.0

Tiles and comments dragged by a long press, finished cards greyed

- A tile is dragged at the finger by a long press anywhere on it, its handle removed (30/11/2026)
- A comment is dragged onto the steps by a long press anywhere on its line, the open card scrolling near its edges (30/11/2026)
- A long press copies a line once lifted where it was, a line held then moved being dragged instead (30/11/2026)
- A swipe leaves the open card where it is while a line is held or dragged (30/11/2026)
- Requires `c975l/core-bundle` ^1.107 (30/11/2026)
- A card kept open with every step ticked keeps its solid top border, on a greyed background (30/11/2026)
- A step's or a feedback's tools go down a line together on the right on a narrow screen, the robot no longer left alone under the line (30/11/2026)
- A step is added in a group of the card or a new one by the Group field beside it, `pilot_add_steps` taking a `group` (30/11/2026)
- A card laid from a template shows a lock on its tile, its result link left to its page (30/11/2026)
- The guided project of the steps names the Group field beside the one adding a step (30/11/2026)

## v1.14.1

References numbered, named to an agent by their number

- A reference shows its number on its tile and at the top of its page, copied by a click (30/11/2026)
- `pilot_doc`, `pilot_write_doc` and `pilot_edit_card` take a file's number as well as its slug, `pilot_docs`, `pilot_doc` and `pilot_write_doc` giving it, through `DocRepository::findByKey()` (30/11/2026)
- A step's or a comment's number shows left of its box (30/11/2026)
- Added a step to the guided project of the numbers, a reference's number on its tile (30/11/2026)

## v1.14.0

Steps dated, numbered and grouped on the card, tools on the tiles

- Renamed Piloting to Pilot in every language, its logo before the name at the top of the column (30/11/2026)
- A step is edited by a double click in a growing text box, with its group, its machine parameters shown once an action is chosen (30/11/2026)
- Raised a step's and a comment's text to `Card::LINE_LENGTH`, 1,500 characters (30/11/2026)
- A step or a comment is copied by a long press of the finger, in `pilot-hold-copy.js` (30/11/2026)
- A step takes up to three screenshots, as a comment does (30/11/2026)
- A step takes a day, the card coming up on the dashboard on the nearest one, kept in `Card::$stepDue` (30/11/2026)
- Each step and comment gets a number of its own, kept in `Card::$lineSeq`, copied by a click and read or given as `line` by the MCP tools (30/11/2026)
- A comment dragged onto the steps becomes the last one, `Card::feedbackToStep()` and the `tostep` gesture (30/11/2026)
- `pilot_edit_step` gives a step its group and its day, and makes a comment a step (30/11/2026)
- An open card shows its count of ticked steps with its progress bar, and its count of comments (30/11/2026)
- The ticked steps a list starts with, and a group all ticked, stay folded from the start and when a step is ticked (30/11/2026)
- An open card moves to another space from « Other space » (30/11/2026)
- The tiles carry the card's tools, its day picked from the calendar and saved at once, its copy, markdown and print, in `_card_tools.html.twig` (30/11/2026)
- The done box of a card is grey until ticked (30/11/2026)
- A tile marks a card laid from a template and one kept open with every step ticked (30/11/2026)
- A tile is dragged by its handle on a touch screen (30/11/2026)
- An open card follows the finger while swiped, then slides out as the next one slides in (30/11/2026)
- A card is added by its title and a description, the pasted list of titles removed (30/11/2026)
- A reference of a single card stays with it once the card is done (30/11/2026)
- Added the `calendar-days` and `pilot-logo` icons, removed `compass` (30/11/2026)
- Added steps to the guided projects of a card and of its steps, moving it to another space and making a comment a step (30/11/2026)
- `StepOrder::fromTemplate()` returns the screenshots of the steps its cards lost, removed once flushed (30/11/2026)
- [BC-Break] Removed `PilotController::cards()`, the route `pilot_project_cards`, `CardFiller::fill()`, `CardFiller::MAX_LINES` and `CardRepository::titlesOf()` (30/11/2026)
- Requires `symfony/routing` ^8.2 (30/11/2026)
- Tests read `AttributeRouteControllerLoader` from the Routing component (30/11/2026)

## v1.13.0

Open card browsed by arrows and swipe

- An open card goes to the card beside on the page by its arrows, the ← → keys or a horizontal swipe, in `pilot-card-modal.js` (27/11/2026)
- Added the `chevron-left` and `chevron-right` icons (27/11/2026)
- Added a last step to the guided project of a card's number, going to the next card (27/11/2026)

## v1.12.1

Refusal of an action not offered named

- An action the card's space is not offered is refused with its own message, `flow.not_offered`, instead of the generic one (27/11/2026)

## v1.12.0

Queue reordered by dragging

- The queued runs are dragged into another order in the runs under way, the machines taking the highest ranked first, the runs of one card keeping their order, in `Run::$priority` (26/11/2026)
- Added `RunOrder` and the route `pilot_runs_order` (26/11/2026)
- Added pilot_order_runs, the queue read or reordered (26/11/2026)
- The runs under way list the runs held first, then the queue in its order (26/11/2026)

## v1.11.3

Recipe agent closes its browser tabs

- The recipe prompt asks the agent to close the browser tabs it opened before its last line, in `PROTOCOL` (26/11/2026)

## v1.11.2

A failed step leaves the other calls queued

- A failed run no longer withdraws the other runs queued on its card, the card failed while a step still to do had its last run fail (26/11/2026)

## v1.11.1

Step name in the runs under way, credit of the step given to the runner

- The runs under way name their step, its action key on hover (26/11/2026)
- A claimed run carries the credit its step spends, given to its command in `PILOT_CREDIT` by the runner (26/11/2026)

## v1.11.0

Piloting settings through the MCP

- Added pilot_templates, pilot_template and pilot_template_save, a template saved laid on its open cards (26/11/2026)
- Added pilot_actions and pilot_action_offer, the spaces offering a machine action (26/11/2026)
- Added pilot_machines and pilot_machine_edit, a machine's runs at once and spaces (26/11/2026)
- Added pilot_collection_save, a space's collection added or set (26/11/2026)
- A step is « To redo » by the steps it needs only, directly or through others, in `Card::staleSteps()` (26/11/2026)

## v1.10.3

Template steps only ticked on their card

- A step laid by the card's checklist template keeps its text and parameters and is never removed on the card, in `Card::renameStep()`, `setStepParams()` and pilot_edit_step, its line on the card page shown without its edit form (26/11/2026)

## v1.10.2

Step folders folded behind their arrow

- A step's files folded by folder behind its arrow, closed at first (`.pilot-step-folder`) (26/11/2026)
- A run's path ending with « / » shown as a folder alone by `Run::getFilesByFolder()` (26/11/2026)

## v1.10.1

Template steps keep their action, recipes leave links

- Added `Card::isTemplateStep()`, a step laid by the card's checklist template keeping the template's action on its line, in `setStepAction()` and in pilot_edit_step (26/11/2026)
- Agent protocol of the runner taking `LINK <url> <words>` for a page a recipe made or changed, shown under its step (26/11/2026)
- Added `Card::keyFits()`, a step's key fitting a template's, its {variables} standing for any words, shared with `StepOrder` (26/11/2026)

## v1.10.0

Search on the dashboard, questions to Donovan

- Search field on the dashboard, its results drawn under it while typing (`pilot-search.js`), its entry taken out of the column (26/11/2026)
- Search results rendered alone by `_search_results.html.twig` for a request from the script (26/11/2026)
- Search results limited to the cards, the files left to their cards and their space (26/11/2026)
- Dashboard search headed by its own title (26/11/2026)
- Donovan's button drawn as the back office's, its name and `Ctrl K` beside the robot (26/11/2026)
- Donovan's conversation kept apart from the back office's, under `pilot_ask_key()` (26/11/2026)
- A card opened in a browser sent to its space's page in its dialog, its own page read by the dialog alone (26/11/2026)
- Card dialog opened without its backdrop during a guided project instead of the card's own page (26/11/2026)
- A card the dialog fails to read said in a notice instead of opening its page (26/11/2026)
- Added `PilotUrls::inSpace()`, a card on its space's page opened in its dialog, the address Donovan's links take (26/11/2026)
- Donovan asked from a panel over the right of every page, as the back office has it, opened by its button of the column or Ctrl/Cmd+K, its conversation kept for the tab, answered from the cards and files the account sees, on the back office's AI key (`PilotAsk`, `PilotAskClient`, `pilot_ask` route answering in the back office assistant's JSON, UiBundle's `ai-assistant.js` on this shell's markup, `pilot_ask_enabled()`, `pilot_ask_key()`) (26/11/2026)
- Added `CardRepository::findHolding()` and `DocRepository::findHolding()`, the cards and files holding any stem of a question (26/11/2026)
- Guided project `pilot-search`, its Donovan step only once the AI key is filled in (26/11/2026)
- Active entry of the column kept on its colour under the pointer (26/11/2026)
- Dashboard entry taken out of the column, the brand leading there and titling the dashboard (26/11/2026)
- Requires `c975l/core-bundle` ^1.101 (26/11/2026)

## v1.9.1

Refusals said in a dialog

- A refused gesture or a failed save said in a dialog over the page or the card, as the back office says it, instead of the browser's alert (`pilot-notice.js`) (25/11/2026)

## v1.9.0

Credits toned by their renewal, outlook by card, title box

- Dashboard's coming days stretched to their row's height, their cards' feet lined up (25/11/2026)
- Credit tiles thickly bordered by the time left before their renewal, the shortfall said in the tile (25/11/2026)
- Late cards and credits outlook headed larger, the outlook shown as card tiles, the one spending most of the credit renewing first ahead (25/11/2026)
- `pilot_credit_outlook` gives each credit's tone (25/11/2026)
- Card title edited in a growing box, kept on one line (25/11/2026)

## v1.8.0

Step-only machine actions, credits outlook, tile progress bar

- [BC-Break] Card page no longer lists the space's machine actions, nor takes the `entrust` gesture: an action leaves only from the step naming it (25/11/2026)
- A step's action parameters edited on its line, typed `name=value; name=value` (25/11/2026)
- `pilot_edit_step` MCP tool: a step's text, machine action and parameters, an undeclared action refused (25/11/2026)
- Step parameters read and written by `PlanStep::paramsText()` and `PlanStep::paramsFrom()`, shared by the template form and the card (25/11/2026)
- `ActionOffer::directKeys()` removed, unused (25/11/2026)
- [BC-Break] `CardFlow::entrust()` takes the action's label and gives the card a step naming the action, run at once: recurring and report actions end with their step ticked instead of a card to validate (25/11/2026)
- `pilot_edit_step` keeps only the parameters whose name the step line accepts (`PlanStep::PARAM_NAME`) (25/11/2026)
- A step's parameter values cut to what a runner takes (`Card::FEEDBACK_PASS_LENGTH`) (25/11/2026)
- Guided project of a machine step names the action and its parameters on the step's line (25/11/2026)
- [BC-Break] A card no longer holds an action of its own: `Card::assign()`, `getAction()`, `getParams()`, `getComment()`, `isRunner()`, `isValidation()`, `CardFlow::launch()`, the `launch` gesture and the enums `Executor` and `CardKind` removed (25/11/2026) **Needs db update**
- [BC-Break] « To validate » state removed: `CardStatus::Review`, `CardFlow::validate()`, the `validate` gesture and the `pilot_validate_run` MCP tool, a step's run done ticking its step (25/11/2026)
- [BC-Break] A plan is a single card laid from its template's steps: `PlanTemplate::isChecklist()`, its form field, a template step's executor and `Plan::cardAfter()` / `runnerCardBefore()` removed (25/11/2026) **Needs db update**
- [BC-Break] A run always names its action: `Run`'s constructor takes it, `RunOutputs::previews()` removed with the card's own run block (25/11/2026)
- Dashboard lists the credits the steps planned before their renewal leave unspent or overspend, with the later steps that could spend them, the nearest first, and the steps they still wait for, one waiting for another credit offered while it holds enough (`CreditOutlook`) (25/11/2026)
- A credit's renewal carried forward month by month on its anniversary once past (`Credit::nextRenewal()`) (25/11/2026)
- `pilot_credit_outlook` MCP tool: the same outlook for the admin (25/11/2026)
- `pilot_credit_set` MCP tool: a credit typed in by hand set by the admin with its renewal, as a browser reads it on a service without an API (25/11/2026)
- A card's tile shows its ticked steps as a bar in its space's colour (25/11/2026)
- `Card::stepAwaitsAll()` and `Card::stepCost()`, the steps a step waits for in turn and what a step still to do spends, `Planning::cardsOf()` listing a planning's cards (25/11/2026)

## v1.7.0

Recipes followed by the runner's agent, pilot home folder

- Runner reads its files in a pilot home, `~/Pilot` by default or `$PILOT_HOME`, an older `~/.config/pilot-runner` still read (`runner/pilot_home.py`) (24/11/2026)
- Pilot home given a `.gitignore` keeping `secrets.yaml` and `work/` out of git, an existing one completed, the work folders under `work/` by default (24/11/2026)
- Sites' tokens read in `secrets.yaml`, a token in `runner.yaml` still accepted (24/11/2026)
- Recipes: `recipes/<key>.md` declared as actions, their text followed by the agent `runner.yaml` names, the prompt on its standard input (24/11/2026)
- A recipe left aside is reported once in the log, not at every round (24/11/2026)
- A `FAILED: <reason>` line fails a run with that reason, whatever its exit code (24/11/2026)
- A run whose command cannot start fails with the reason instead of staying under way (24/11/2026)
- An unreadable recipe or `actions.yaml` no longer stops the runner, the last readable `actions.yaml` kept (24/11/2026)
- A `timeout` that is no positive number refused for a recipe, ignored for a script (24/11/2026)
- A recipe with `browser: true` runs alone unless it sets `exclusive: false` (24/11/2026)
- A token still in `runner.yaml` pointed out at start (24/11/2026)
- Guided step of a new machine names `secrets.yaml` for its token (24/11/2026)
- `actions.yaml` and `recipes/` read again at each round, an action added offered without restarting (24/11/2026)
- `pilot-open.py` reads its folders in the same pilot home (24/11/2026)
- Who asked for a run handed to its command as `PILOT_REQUESTER` (24/11/2026)
- `timeout` of an action, or of the agent for a recipe, stops its command past it and fails the run (24/11/2026)
- Runner tests in `runner/tests`, run by `composer runner-test` and the CI (24/11/2026)
- README shows how a step runs and the pilot home as diagrams (24/11/2026)

## v1.6.1

Card number shown on its tile

- The card's number shown on its tile, named to an agent without opening it (24/11/2026)

## v1.6.0

Share links removed, card number shown, runs named after who asked

- [BC-Break] The read-only and editing links of a card removed with `ShareController`, its `pilot_share*` routes, the `share`, `unshare`, `lend` and `unlend` gestures and the `c975l_pilot_share_write` limiter, an agent reading a card by its number instead (24/11/2026)
- [BC-Break] `Card::share()`, `unshare()`, `getShareToken()`, `lend()`, `unlend()`, `getEditToken()`, `isNoteShared()`, `shareNote()` and the second argument of `addFeedback()` removed, with the `share_token`, `edit_token` and `note_shared` columns (24/11/2026)
- [BC-Break] `CardMarkdown::read()`, `framed()`, `SHARED_TAG` and the second argument of `write()` removed, its constructor no longer taking a `DocRepository` (24/11/2026)
- [BC-Break] `CardImages::renewFeedback()`, `DocRepository::isCitedByAnotherCard()` and `PilotController::SHARE_HEADER` removed (24/11/2026)
- `pilot_card` and the MCP server's instructions no longer frame text between `<shared>` tags (24/11/2026)
- The card's number shown above its title in its dialog, copied by a click (24/11/2026)
- The guided project `pilot-share` replaced by `pilot-number`, copying a card's number (24/11/2026)
- A run keeps the name of the member who asked for it (`Run::getRequester()`, `CardFlow::displayName()`), handed to the runner as `requester` and to its commands as `{requester}`, empty when nobody signed in asked (24/11/2026)
- A step whose machine action is edited in a card's dialog saved again instead of answering a 404 page (24/11/2026)

## v1.5.0

Pages opened by a remembered login, Codacy grade shown

- `.markdownlint.json` allows only the `p` and `img` elements the centred banner uses (23/11/2026)
- README shows the Codacy grade badge (23/11/2026)
- Runner drops its unused `json` import (23/11/2026)
- Piloting pages opened by a remembered login, the settings still asking for a typed one (23/11/2026)

## v1.4.1

README banner centred, showcase film shown

- The contents of the README shown as a plain list again under its reference (23/11/2026)
- README banner centred, the showcase film's poster under the links, opening its YouTube video (23/11/2026)
- README support tip moved under its "Why" section (23/11/2026)

## v1.4.0

Up to three screenshots per comment, ticked comments folded

- A comment takes up to three screenshots, pasted one after the other, chosen together or added one by one from its line, each taken off by its cross (23/11/2026)
- The ticked comments a card's list starts with folded under one heading, closed by default, on the card and on its shared page (23/11/2026)
- [BC-Break] `Card::setFeedbackImage()` replaced by `setFeedbackImages()`, `addFeedbackImage()` and `removeFeedbackImage()`, a single screenshot kept from before read as a list of one (23/11/2026)
- README opened on a short overview for humans, the reference folded below it (23/11/2026)
- The note, steps and comments written through a card's editing link marked as such (`Card::isNoteShared()`, `s` on a line) and handed to an agent by `pilot_card` between `<shared>` tags, a member's rewrite taking the mark off (23/11/2026)

## v1.3.0

Runs cancelled and validated by MCP, merges kept under the ceiling

- `pilot_merge_cards` refuses two cards whose checklists would pass 300 lines together (23/11/2026)
- The README says a guest reads the file attached to a card given to it (23/11/2026)
- `pilot_cancel_run` withdraws a run queued or under way, as the card's cancel gesture (23/11/2026)
- `pilot_validate_run` accepts what a machine produced on a card under review, as the card's validate gesture (23/11/2026)
- `pilot_tick_step` ticks a comment too, by its index from `pilot_card` (23/11/2026)

## v1.2.2

Comment added by Enter sent once

- A comment added by Enter in a card's dialog sent once, no longer a second time as the card is read again (21/11/2026)

## v1.2.1

File opening links on by default, runner kept alive on a broken claim

- The address of a card an agent hands on opening it in its dialog over its space's page (`PilotUrls::shared()`) (21/11/2026)
- The config `pilot-open-scheme` set to `pilot-open` by default, the files under a step opened on the computer from the install, `none` leaving the paths as text (21/11/2026)
- The reference runner skipping a round whose claim answer is no JSON instead of stopping (21/11/2026)
- « Delete permanently » in English instead of « Delete for good » (21/11/2026)

## v1.2.0

Machine actions kept to their spaces, dashboard refreshed as runs end

- A machine action queued only on a space it is offered to, whoever names it: a step, an editing link, an agent or a report (21/11/2026)
- A card's markdown rewriting its reference only when no other card cites it, an editing link no longer changing a file of the whole space (21/11/2026)
- The machine's own data a run writes (a `.json`, a `.log`) no longer shown under its step (21/11/2026)
- The dashboard and a space's page refreshed once a run ends, the progress of the runs under way moving in place (21/11/2026)
- A `LINK <url> [words]` line of a runner's command leaving a link under its step once done, a draft post to approve for instance (`Run::getLinks()`) (21/11/2026) **Needs db update**
- « Fold all » folding only the step groups entirely ticked, those still to do left open (21/11/2026)
- Only the ticked steps a checklist starts with folded, those further down staying in place among the open ones (21/11/2026)
- Turbo Drive left out of the piloting pages again, a guided project reaching a card's own page (21/11/2026)
- A click on a guided project's panel no longer closes the + panel its next step points into (21/11/2026)
- Feedback screenshots renamed when a card's share or editing link is taken back, the addresses its former holder had answering nothing (21/11/2026)
- Shared pages sent with `Referrer-Policy: no-referrer` and a Content-Security-Policy loading only the site's images (21/11/2026)
- [BC-Break] Writes through an editing link limited to 300 per link and per hour (`c975l_pilot_share_write`), then answered 429, the page's own form shown again with the reason (21/11/2026)
- A card's checklist kept to 300 lines (`Card::MAX_CHECKLIST`), a step, a feedback or a markdown past it refused with the reason (21/11/2026)
- [BC-Break] An action worded only by the machine that declared it first, the next one taking over once it is deleted (`ActionRepository::declare()` takes the machine) (21/11/2026) **Needs db update**
- The same message whether an email added to a space's members has an account or not (21/11/2026)
- A run's files limited to 200 and 500 MB together (`RunOutputs::MAX_FILES`, `MAX_RUN_BYTES`), a file beyond answered 413 (21/11/2026)
- A report's action its space is not offered refused with the reason, no card made (21/11/2026)

## v1.1.1

Guided project handing a step to an AI agent

- `pilot-agent` guided project: a step handed to an AI agent, working on the card through the site's MCP endpoint (21/11/2026)
- MCP files tools opened to a contributor of the space at least, as their page, a guest no longer reading every file of its space (21/11/2026)

## v1.1.0

Demo automation space, php-http/discovery plugin allowed

- A demo automation space: a machine that never runs, a run already done with its report and files, an action left to launch (21/11/2026)
- `php-http/discovery` plugin allowed in `allow-plugins`, so `composer qa` no longer stops on its prompt (21/11/2026)
- The coming days of the planning laid out side by side instead of one under another (21/11/2026)

## v1.0.0

First stable release: own look, machine feedback, credits, MCP server

- [BC-Break] Unknown runner tokens limited to 20 per address and per hour (`c975l_pilot_runner_denied`), the address then refused with 429 (21/11/2026)
- The reference runner leaves aside a site in plain `http://` off this computer (21/11/2026)
- « Security of the runner API » in the README (21/11/2026)
- [BC-Break] A run debits only the credit its step's cost names, any other `spent` key ignored (21/11/2026)
- A run's end no longer reads a paid service's balance, left to the morning refresh and the Dashboard's button (21/11/2026)
- A credit's API key never shown back on its form, left empty to keep it (21/11/2026)
- A step added through the editing link to a card following a checklist template refused, the page saying why (21/11/2026)
- Merging a card with steps into a card following a checklist template refused (21/11/2026)
- A duplicated card leaves out who ticked its steps and the machine's reasons (21/11/2026)
- The open feedback handed to a machine in whole lines, those that do not fit waiting for the next pass, said beside the button (21/11/2026)
- No shared run given while an exclusive one waits, so that the machine empties for it (21/11/2026)
- A step's files listed without being read (21/11/2026)
- An icon without `viewBox` no longer breaks its markup (21/11/2026)
- Guided projects for plan templates, machine runs and credits, and a « Fold all » step (21/11/2026)
- [BC-Break] The piloting pages drawn by the bundle's own stylesheet (`sass/pilot.scss`, light or dark as the system is) and SVG icons (`pilot_icon()`), no longer by EasyAdmin, Bootstrap nor Font Awesome (21/11/2026)
- Runner buttons in blue, ticked boxes in grey, the steps to do in the strongest ink, files coloured by kind, « To redo » in yellow, bins in red (21/11/2026)
- A machine's settings form no longer fails on its title (21/11/2026)
- « Fold all » / « Unfold all » over a card's step groups when it has several (`assets/js/pilot-fold-all.js`) (21/11/2026)
- The card's dialog keeps its top where it opened, a card growing or shrinking moving its bottom only (21/11/2026)
- A card following a checklist template takes no step added by hand, from its page or the MCP (`Card::takesStepsByHand()`), its steps coming from the template; its step groups headed more clearly and its bins pale red until pointed at (21/11/2026)
- Guided projects in the 12000 block (`PilotGuidedProjectProvider`): creating a space, adding a card, giving it its steps and feedback, sharing it by a link, adding a runner machine, their narrations in `pilot_narration` (21/11/2026)
- The guided-project panel mounted on the piloting pages (`pilot_guided_project_mount()`, ConfigBundle's script loaded beside the bundle's) (21/11/2026)
- Logo, README and skill aligned with the other bundles before going public (21/11/2026)
- A demo dataset (`PilotDemoFixtureProvider`): two spaces, their collections and cards, in the site's locale (21/11/2026)
- Turbo Drive left out of the piloting pages, which failed to show a card's own page (21/11/2026)
- Requires c975l/core-bundle ^1.96 (21/11/2026)
- The runner's compiled Python no longer tracked by git (21/11/2026)
- A step no longer lists its run's markdown answer among its files, and a run recorded without a machine counts in no usual duration (21/11/2026)
- A step shows when and by whom it was made, its run's files and machine or its tick kept to the minute with the initials of who ticked it, and is marked to redo when an earlier step was redone after its files (21/11/2026)
- The paths under a step open the folder or the file on the computer through a `pilot-open://` link (`pilot-open-scheme`, `runner/pilot-open.py`) (20/11/2026)
- The paths of the files a step's run wrote shown under the step, named by `FILE` lines of its command (20/11/2026)
- A run's progress estimated from its action's usual time while its command reports less, written « ≈ » (20/11/2026)
- Several runs at once on a machine, as many as its « Runs in parallel » setting, an action marked `exclusive: true` running alone (20/11/2026)
- Piloting tools on the site's MCP endpoint (`PilotMcpProvider`, c975l/core-bundle ^1.96): an agent acting with its token's account lists, reads, adds, edits, sorts, merges, closes, deletes, ticks, runs and comments the cards of the spaces it sees, and reads and writes their files (20/11/2026)
- `Card::absorb()` merges another card into one, `CardRemoval` deletes a card from its page as from the MCP (20/11/2026)
- A card's address made absolute on demand by `PilotUrls::card()` (20/11/2026)
- The spaces' menu folded behind a burger on a phone (20/11/2026)
- A step's badges and buttons going down a line on a narrow screen instead of squeezing its text letter by letter (20/11/2026)
- A card's title in its dialog kept to a reasonable size (20/11/2026)
- A run's text wrapped to the dialog's width (20/11/2026)
- [BC-Break] Run journal removed: `Run::getLog()`, the `log` column, the `$log` argument of `Run::finish()` and `RunQueue::finish()`, the `log` field the runner sent and `label.log` (20/11/2026)
- A step's run no longer shows its output under the card, only its message on its step (20/11/2026)
- The claimed run carries the card's date as `due`, given to the runner's commands as `{due}` (20/11/2026)
- A `RESULT <url>` line of a runner's command sets the card's result address (20/11/2026)
- The space's badge on a card's tile leads to that space instead of opening the card (20/11/2026)
- A step or a feedback deleted by its bin, once confirmed (20/11/2026)
- The ticked steps of a card following a checklist template never folded (20/11/2026)
- Several ticked steps in a row shown open, folded only by a click on their heading (20/11/2026)
- [BC-Break] Send-back with a free comment replaced by the open feedback handed to the machine: the `sendback` gesture becomes `feedbackrun`, `CardFlow::sendBack()` becomes `CardFlow::treatFeedback()`, `label.comment`, `label.send_back`, `flow.comment_needed` and `flow.comment_dash` removed (20/11/2026)
- The feedback a run was handed ticked once done, a line the machine left open (`FEEDBACK <n> <reason>`) keeping its reason under it (20/11/2026)
- Credits read by the site from each service's API with the account's own key, kept encrypted, every morning (`c975l:pilot:credits-refresh`), from the Dashboard's button: ElevenLabs, D-ID and Expo builds by platform (20/11/2026)
- What a run spent (`SPENT <credit> <amount>` lines) taken off a credit typed in by hand in one atomic update (`CreditRepository::spend()`) (20/11/2026)
- The source address left off a card's tile, kept on its page (20/11/2026)
- The files a step's last run produced listed under that step, those left on the machine opened through `pilot-open://` (20/11/2026)
- [BC-Break] A step's planned day removed: `Card::setStepDue()`, the `stepdue` gesture, `@YYYY-MM-DD` after a step in the markdown and `label.step_due` (20/11/2026)
- [BC-Break] Spaces and collections out of the settings: a space made from the + of the column and set from the gear of its page, a collection in place; `CardSetType` removed (20/11/2026)
- [BC-Break] Balances no longer sent by a machine: `/api/pilot/runner/credits`, `CreditRepository::report()`, `Machine::servesAll()`, the runner's `credits` command and the `manual` column removed, a credit naming no service being typed in by hand (20/11/2026)
- The piloting opened from the back office's « Liens » in a tab of its own, no longer from a « Pilotage » section (20/11/2026)
- A settings row opening its edit form wherever it is clicked (20/11/2026)

## v0.6.0

Screenshots on the comments, ticked steps kept in place

- A screenshot on each feedback, pasted, dropped or sent, served by its random name and handed to an AI by the robot button (19/11/2026)
- Feedback called comments on screen (19/11/2026)
- [BC-Break] Feedback no longer marked still to decide: `Card::toggleAsk()`, the `stepask` gesture, the « ? » prefix and `label.feedback_ask`, `label.feedback_decided`, `label.feedback_to_decide` removed (19/11/2026)
- A ticked step left in its place, struck through, several ticked in a row folded together where they stand (19/11/2026)
- The field of a step or a feedback added by Enter kept focused for the next one (19/11/2026)
- A step or a feedback being added sent when focus leaves its field (19/11/2026)
- Fixed the robot button copying nothing, its method clashing with Stimulus's own `context`; shown as a plain icon like its neighbours (19/11/2026)
- A card downloaded as markdown or printed as a PDF from its dialog (19/11/2026)
- A reference deleted from its page, the cards citing it staying without one (19/11/2026)
- Headings of a reference's detail kept to the size of its text (19/11/2026)
- A run's file missing from the site said too heavy or erased, no longer only too heavy (19/11/2026)
- A feedback handed to an AI copied with the card's title and pitch only, not its other feedback (19/11/2026)
- The buttons and badges of a step or a feedback centred on the line of its box, a ticked step keeping the room of its handle (19/11/2026)
- The screenshot of a feedback opened full size in a dialog over the card, no longer in a new tab (19/11/2026)
- The screenshot of a feedback opened full size over the shared page as well, without a script (19/11/2026)

## v0.5.0

Piloting on its own pages at /pilot, shared by the members of each space

- [BC-Break] Piloting pages moved out of the back office to `/pilot`, on a shell of their own (19/11/2026)
- [BC-Break] Piloting routes renamed `pilot_*`, their controllers moved to `Controller\` and their templates to `pilot/` (19/11/2026)
- [BC-Break] The Planning renamed Dashboard, its route `pilot_dashboard` and its template `dashboard.html.twig` (19/11/2026)
- [BC-Break] Settings moved from EasyAdmin to the piloting pages, the CRUD controllers removed (19/11/2026)
- [BC-Break] `Management\ScriptProvider` and the guided projects removed, no piloting screen left in the back office (19/11/2026)
- [BC-Break] Objectives removed, a release being a dated card: `DocKind::Objectives`, `pilot_project_objectives`, `pilot_doc_task`, `Doc::toggleTask()`, `DocRepository::objectivesOf()` (19/11/2026)
- [BC-Break] A space's slug refused when it is one of the piloting pages' own words (19/11/2026)
- A « Dashboard » link in the back office's « Pilotage » section opening the piloting pages (19/11/2026)
- Addresses following the levels: `/pilot/{space}`, then `/pilot/{space}/{id}` for a card (19/11/2026)
- Projects called spaces on screen (19/11/2026)
- Collections in a space, each with its word for one card and its checklist template, laid on each card added to it, shown as tabs on the space's page, set up there or in the settings (19/11/2026)
- A source and a result link on each card, shown as links in its dialog, each edited by its pencil, and on its tile (19/11/2026)
- The + and gear panels closed by a click beside them or by Escape (19/11/2026)
- A planned day on each step (a release, a publication), set in place in the card's dialog, written `@YYYY-MM-DD` in its markdown and shown with the next step on its tile (19/11/2026)
- Days coloured by their nearness: purple once past, red within two weeks, orange within a month, green within two months (19/11/2026)
- A deletion asked in a dialog of its own, as the back office asks it (19/11/2026)
- The done cards folded in their collection's tab, on a darker grey, read when the fold opens (19/11/2026)
- [BC-Break] A card following a checklist template no longer reorders its steps, its template alone ordering them (`StepOrder::permute()` removed) (19/11/2026)
- A queued step no online machine serving the space declares said so beside it (`Machine::canRun()`) (19/11/2026)
- A tile naming its state only when it is not « to do » (19/11/2026)
- [BC-Break] A machine action only leaves by its button: neither a step ticked nor a step's run done queues the next one, `CardFlow::tick()` returning the card and `runFinished()` nothing (19/11/2026)
- A space's page with its open cards as tiles on a tint of its colour and the done ones folded on a grey background (19/11/2026)
- A card added from the + of its tab, in one line sent by Enter or several from a pasted list, a title already there left aside (19/11/2026)
- A card laid from a template following it when the template is saved (19/11/2026)
- Members of a space added by the email of their account, as guest, contributor, editor or owner (19/11/2026)
- Every piloting page and gesture checked against the account's role, every list kept to what it sees (19/11/2026)
- A card given to members of its space from its dialog, a guest seeing only those (19/11/2026)
- A machine serving the spaces chosen for it, every one when none is (19/11/2026)
- A card deleted for good with its runs and their files by one button, once the browser asked (19/11/2026)
- A template step whose title holds a `{variable}` recognised on the cards that filled it, its tick kept when the template is saved (19/11/2026)
- Feedback on a card (a fix, an idea), listed after its steps, ticked once dealt with, marked still to decide by a click or a « ? » first (19/11/2026)
- Feedback added from the card's dialog or through its editing link, written as `## Feedback` in its markdown (19/11/2026)
- A done card opened again once one of its boxes is to tick: a step unticked, a step or a feedback added (19/11/2026)
- Steps gathered in groups (Book, Film…) set on the template, each folding on the card, open from the start, written as `### Group` in its markdown (19/11/2026)
- A card without a date dragged onto another space of the column to move it there, a dated one keeping its place on a space's page (19/11/2026)
- A done card put back to do from its tile, the dialog naming the gesture (19/11/2026)
- Open feedback counted on the card's tile (19/11/2026)
- `PlanFactory::steps()` gives a checklist template's steps as a card's boxes (19/11/2026)
- A long step or feedback wraps beside its box, aligned on its first line, instead of dropping below it (19/11/2026)
- A robot button on each open step and feedback copies it with the card's markdown, for an AI session (19/11/2026)
- Ticked steps folded at the end of their group, closed by default and no longer dragged (19/11/2026)
- A card's editing link lent only by an account that may hand it to a machine (19/11/2026)
- A report's action launched on the page's space only when the report shows it there (19/11/2026)
- The piloting column saying what the piloting pages hold (19/11/2026)
- The reason a failed step run stopped written under the step (19/11/2026)
- A runner action renaming its card, by a `title` on `runs/{id}/finish` (a `TITLE <text>` line for the reference runner) (19/11/2026)
- The AI copy button last on a step's line, and gone from the steps of a card following a template (19/11/2026)
- The ticked steps of a card following a template kept in place, the others folded together under the step field (19/11/2026)
- A card dropped on the collections' + opening its name, the card going into the new collection (19/11/2026)
- [BC-Break] Characters become cards of a collection of sheets: `DocKind::Character`, `Doc::getImage()`, `Doc::IMAGE_DIRECTORY`, the route `pilot_doc_image`, `_character.html.twig` and the import of the artifact's character sheets removed (19/11/2026)
- Collections of sheets: their cards as tiles with a picture, without steps nor state (19/11/2026)
- A card's picture sent, replaced or removed, kept under `private/pilot/cards` (19/11/2026)
- Collection tabs ordered by dragging and renamed by a double click (19/11/2026)
- [BC-Break] Every card in a collection of its space, one saved without any going to the space's first, made when missing (`CardHomeListener`) (19/11/2026)
- A deleted collection handing its cards to another, from its tab or the settings, the last one holding cards kept (19/11/2026)
- The « waiting on » badge of a card shown only once set (19/11/2026)

## v0.4.0

Cards edited in place and shared by a reading or editing link

- A checklist step naming an action is launched by hand from its ▶ button (18/11/2026)
- The machine work under way shown first on the Planning and on each project (18/11/2026)
- A step's machine action launched from a named button right after its text, its run under way shown in its place (18/11/2026)
- A failed step run shown as a badge on that step instead of a block (18/11/2026)
- Validating the run of a checklist step ticks that step and goes on to the next, instead of closing the card (18/11/2026)
- Enum cases quoted by the shipped skill recognised by its test (18/11/2026)
- Planning without « Later » nor folding of its cards, the later months headed larger than the days (18/11/2026)
- Planning listing only the days holding a card, cards added from a project's page only (18/11/2026)
- Planned spending of each later month titled above its badges (18/11/2026)
- A card's date and its done tick, shown small like on the tiles, right under its badges (18/11/2026)
- A card's title, note, awaited answer and file edited in place by a click on them, the « Edit » form removed (18/11/2026)
- A card's file set back to « None » without an error (18/11/2026)
- A card shared outside the back office by a secret link, read-only or editing (18/11/2026)
- A share link copied by a click, kept until the cross beside stops it (18/11/2026)
- A project's page listing all its cards together, the dated ones first (18/11/2026)
- Files renamed references in the piloting pages (18/11/2026)
- Guided project « Share a card » (18/11/2026)
- A plan template can make a single card whose checklist is its steps (18/11/2026)
- The templates offered on a project linked from its page to their form (18/11/2026)
- A project's objectives ticked on its page with the tick of the cards, each box dated when reached (18/11/2026)
- A project renamed in place by a click on its name, its colour picked beside it (18/11/2026)
- `ActionOffer` gives the machine actions a project offers, for the back office and the shared card (18/11/2026)
- A project's references shown as tiles opening in the dialog, one used by a single open card left on that card (18/11/2026)
- A reference's page listing the cards pointing to it, the open ones first, then the done ones, and adding a card already pointing to it (18/11/2026)
- A card's description written in markdown and shown laid out, its steps renamed, removed and added in place, a new card opened at once (18/11/2026)
- A step's text and machine action edited by a click on it, like the card's other fields, its button named after the action alone (18/11/2026)
- [BC-Break] Runs hold their own action, parameters and step (18/11/2026)
- A card's machine steps queued one after the other, each one done ticking its step, a failure withdrawing the rest (18/11/2026)
- A checklist template saved lays its steps on its open cards, each keeping its ticks and its own steps (18/11/2026)
- Shared card page laid out, steps first, a long description and the markdown rewrite folded (18/11/2026)
- A step moved up from a card's editing link, and a markdown rewrite that only moves the steps, carried to the template like a drag (18/11/2026)
- A card's steps reordered by dragging their handle, the order carried to its checklist template and its other open cards (18/11/2026)
- A card linking the template its plan comes from (18/11/2026)
- A step's run under way no longer repeated in the machine block at the bottom of the card (18/11/2026)
- Reference runner shipped in `runner/` (`pilot-runner.py`, example `runner.yaml` and `actions.yaml`), serving several sites (18/11/2026)
- A run withdrawn on its own as `RunStatus::Cancelled` (18/11/2026)
- A run held by a machine stopped at its next heartbeat, the reference runner stopping the command and its children (18/11/2026)
- The card's launch button kept only when no step carries its action, a withdrawn run no longer shown as failed (18/11/2026)
- A card duplicated from its page, its steps unticked, the copy opened in its place (18/11/2026)
- A field saved by the click closing the card's dialog, the page reloaded once it is (18/11/2026)
- A card refreshed every few seconds while one of its runs waits or works (18/11/2026)
- A checklist step greyed out and its ▶ disabled until the steps it waits for are ticked, the previous one unless its template step names others, its box still ticked by hand (18/11/2026)
- A step's machine run done queues the next step's action, like a tick by hand (18/11/2026)
- A card's runs taken by the machines one at a time (18/11/2026)
- A step removed withdraws its run under way, the runs of the other steps following them (18/11/2026)
- Steps of the same text each kept with their tick when a template or a markdown rewrite lays them again (18/11/2026)
- A checklist template saved leaves the plans of a card per step alone (18/11/2026)
- A note's headings and field lines kept by a markdown rewrite (18/11/2026)
- Objectives boxes counted like the page draws them: numbered or quoted ones included, code blocks left out (18/11/2026)
- A card's title cut to the length of its column (18/11/2026)
- Steps' runs read once per card page (18/11/2026)
- Repositories sorting with `SortDirection` (18/11/2026)
- Guided project « Edit a card in place » (18/11/2026)

## v0.3.0

Characters, answers awaited and step costs in the piloting pages

- A card can wait on someone's answer, listed under « Waiting for an answer » on the Planning (17/11/2026)
- Characters shown as cards with their portrait, their sheet opening in the dialog with the portrait at full size to download (17/11/2026)
- A file's picture kept under `private/pilot/docs`, declared to the offsite backup (17/11/2026)
- A checklist step can spend a credit, shown against the balance left and in red when it is short (17/11/2026)
- The dialog opens files as well as cards, their address kept as `#doc-<slug>` (17/11/2026)
- Files' markdown rendered with tables and task lists, typed HTML escaped (17/11/2026)
- Actions declared by a machine as a card's own never show as buttons of the project's page (17/11/2026)
- Actions in the machine's order, with what they do shown on hover (17/11/2026)
- Sections of the Planning and of a project's page folded by a click on their heading, remembered in the browser (17/11/2026)
- A charter unfolded on its project's page (17/11/2026)
- A checklist step can name a machine action, the card handed to it as soon as the step before is ticked (17/11/2026)
- A card's file chosen among its project's, or a new one created, from its dialog; a file's title and two floors edited on its page (17/11/2026)
- Cards ordered by hand inside a backlog or a day, by dragging them (17/11/2026)
- A credit's monthly budget, compared on the Planning with what the planned steps spend each month (17/11/2026)
- Guided project « Write a file »: a file found, opened on its own page, then rewritten (17/11/2026)
- A project's objectives written at the top of its page, in a file of kind objectives created from there the first time and edited in the dialog (17/11/2026)
- Guided project « Write a project's objectives » (17/11/2026)

## v0.2.0

Projects listed in the piloting pages, runner API

- Projects listed in a column on the left of the piloting pages, out of the EasyAdmin sidebar (17/11/2026)
- Runner API under `/api/pilot/runner`: claim, progress, files and finish, each machine with its own token (17/11/2026)
- A card handed to a machine from its page, among the actions offered on its project, then validated or sent back with a comment (17/11/2026)
- Settings screens for projects, plan templates, actions, machines and credits, as sidebar entries (17/11/2026)
- Credits of the paid services on the Planning, reported by a machine or typed in by hand (17/11/2026)
- Plans created on a project's page from a template, their cards following each other (17/11/2026)
- Plan templates offered only on the projects chosen for them (17/11/2026)
- Recurring actions of a project as buttons on its page (17/11/2026)
- « To validate » card status (17/11/2026)
- Planning deadlines of the artifact imported as dated cards (17/11/2026)
- « This week » becomes « Planning »: late cards, the coming days, then the later deadlines by month (17/11/2026)
- Project colours shown under a Content-Security-Policy refusing style attributes, in the piloting pages and the list of projects (17/11/2026)
- « Planning » opens the piloting section of the sidebar, with `c975l/core-bundle` 1.93 (17/11/2026)
- Card notes keep their line breaks and their links clickable (17/11/2026)
- The project badge left out of the cards on the project's own page (17/11/2026)
- Cards shown as tiles side by side in the project's colour, lifted on hover, their date in red once late and amber within two weeks, with the count of steps done (17/11/2026)
- A card opened in a dialog over the page, its address kept as `#card-<id>` (17/11/2026)
- Projects of the left column ordered by drag and drop (17/11/2026)
- A card added in one line on a project's page or under a day of the Planning, every coming day listed (17/11/2026)
- Title, note and checklist of a card edited in its dialog, which stays open (17/11/2026)
- A card dragged to another day of the Planning or to its project's backlog (17/11/2026)
- Plan template steps edited one under the other, each titled by its title (17/11/2026)
- « Hand to a machine » folded on the card page, with what it does (17/11/2026)
- A file downloads as one markdown file (17/11/2026)
- A file's detail unfolded by a click on its title and summary (17/11/2026)
- « Under way » on the Planning and a project's page: the runs waiting or held by a machine, with their progress, one still waiting withdrawn (17/11/2026)
- Reports: a table a machine sends as a `<key>.report.json` file of a run, shown on its project's page (and on the Planning or on the projects matching its sites), each row offering the actions it names (17/11/2026)
- A gesture refused in a card's dialog says why, the dialog staying open (17/11/2026)
- The actions asking nothing offered as one-click buttons on a card (17/11/2026)
- A claimed run carries its card's note, project and file, and a `<slug>.doc.md` file it sends writes that file and attaches it to the card (17/11/2026)
- A card opened on its own page during a guided project, whose panel a modal dialog would block (17/11/2026)
- `c975l:pilot:machine-add`: registers a machine and prints its token once (17/11/2026)
- Files sent by the machines kept under `private/pilot/runs` and declared to the offsite backup (17/11/2026)
- Guided projects to start a plan from a template and to register a machine (17/11/2026)

## v0.1.0

Piloting screens in the back office, with the import of the Pilotage artifact

- Projects, cards (backlog without a date, planning with one), files on two floors, plans, runs and runner machines (17/11/2026)
- « This week », a page per project with its backlog, the search and the page of a card, in the sidebar with one entry per project (17/11/2026)
- `pilot-horizon-days`: days shown in « This week » (17/11/2026)
- Guided project « Schedule a card » (17/11/2026)
- `c975l:pilot:import`: imports an export of the Pilotage artifact, a second import updating the first (17/11/2026)
