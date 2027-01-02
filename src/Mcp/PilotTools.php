<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Mcp;

use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Exception\FlowException;
use c975L\PilotBundle\Form\PlanStep;
use c975L\PilotBundle\Repository\ActionRepository;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Repository\CardSetRepository;
use c975L\PilotBundle\Repository\DocRepository;
use c975L\PilotBundle\Repository\ProjectRepository;
use c975L\PilotBundle\Repository\RunRepository;
use c975L\PilotBundle\Security\PilotAccess;
use c975L\PilotBundle\Service\CardFiller;
use c975L\PilotBundle\Service\CardFlow;
use c975L\PilotBundle\Service\CardMarkdown;
use c975L\PilotBundle\Service\CardRemoval;
use c975L\PilotBundle\Service\PilotUrls;
use c975L\PilotBundle\Service\RunOrder;
use c975L\PilotBundle\Service\StepOrder;
use Doctrine\ORM\EntityManagerInterface;
use Mcp\Server\Exception\ToolCallException;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

// The piloting as MCP tools, acting with the rights of the agent token's account
class PilotTools
{
    use AccountTools;
    use CollectionTools;

    // Cards a search or a list gives at most
    public const int LIMIT = 50;

    public function __construct(
        private readonly ProjectRepository $projectRepository,
        private readonly CardRepository $cardRepository,
        private readonly CardFiller $cardFiller,
        private readonly CardFlow $cardFlow,
        private readonly CardMarkdown $cardMarkdown,
        private readonly PilotUrls $pilotUrls,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly CardSetRepository $cardSetRepository,
        private readonly CardRemoval $cardRemoval,
        private readonly TranslatorInterface $translator,
        private readonly DocRepository $docRepository,
        private readonly PilotAccess $pilotAccess,
        private readonly ActionRepository $actionRepository,
        private readonly RunOrder $runOrder,
        private readonly RunRepository $runRepository,
        private readonly StepOrder $stepOrder,
    ) {
    }

    // The spaces served, with their open cards counted and the names of their collections
    /** @return list<array{slug: string, name: string, open: int, collections: list<string>}> */
    public function spaces(): array
    {
        $scope = $this->scope();
        $open = $this->cardRepository->countOpenByProject($scope);

        return array_map(fn (Project $project): array => [
            'slug' => $project->getSlug(),
            'name' => $project->getName(),
            'open' => $open[(int) $project->getId()] ?? 0,
            'collections' => array_map(static fn (CardSet $cardSet): string => $cardSet->getName(), $this->cardSetRepository->findOfProject($project)),
        ], $this->projectRepository->findOrdered($scope));
    }

    // Cards whose title or note holds the words or whose number they are, else the open cards of a space, else the open cards due today or late
    /**
     * @param ?string $space  slug of a space, to list its open cards
     * @param ?string $search words looked for in the titles and notes, or the number of a card, closed cards included
     *
     * @return list<array{id: ?int, title: string, space: string, collection: ?string, status: string, due: ?string, steps: string}>
     */
    public function cards(?string $space = null, ?string $search = null): array
    {
        $scope = $this->scope();
        $words = trim((string) $search);
        $cards = match (true) {
            '' !== $words => $this->cardRepository->search($words, $scope, self::LIMIT),
            null !== $space && '' !== trim($space) => $this->cardRepository->findOpen($this->space($space), $scope),
            default => $this->cardRepository->findDatedUntil($this->clock->now(), $scope),
        };

        return array_map($this->summary(...), \array_slice($cards, 0, self::LIMIT));
    }

    // A card or numbered reference as markdown with step and comment indices, groups, actions and last runs
    /**
     * @param int $card number of the card, or of a reference, both sharing one sequence
     *
     * @return array{kind: 'reference', number: ?int, url: string, markdown: string}|array{kind: 'card', url: string, sourceUrl: ?string, resultUrl: ?string, markdown: string, steps: list<array{index: int, text: string, done: bool, number?: int, group?: string, due?: string, action?: string, run?: string, message?: string}>, comments: list<array{index: int, text: string, done: bool, number?: int, origin?: string}>}
     */
    public function card(int $card): array
    {
        $doc = $this->reference($card);
        if ($doc instanceof Doc) {
            return ['kind' => 'reference', 'number' => $doc->getId(), 'url' => $this->pilotUrls->doc($doc), 'markdown' => $doc->toMarkdown()];
        }
        $found = $this->served($card);

        return [
            'kind' => 'card',
            'url' => $this->url($found),
            'sourceUrl' => $found->getSourceUrl(),
            'resultUrl' => $found->getResultUrl(),
            'markdown' => $this->cardMarkdown->write($found),
            'steps' => $this->withRuns($found, $this->indexed($found->getSteps())),
            'comments' => $this->indexed($found->getFeedback()),
        ];
    }

    // A card added to a space, with its note and its date when given, in the collection named laid with its checklist template as the page adds it there, else in the space's first collection
    /**
     * @param string  $space      slug of the space
     * @param string  $title      title of the card
     * @param ?string $note       free text under the title
     * @param ?string $due        day it is planned for, as YYYY-MM-DD, left in the backlog without one
     * @param ?string $collection name of a collection of the space, as pilot_spaces lists them, its template laying the card's steps
     *
     * @return array{id: ?int, url: string}
     */
    public function addCard(string $space, string $title, ?string $note = null, ?string $due = null, ?string $collection = null): array
    {
        $project = $this->space($space, PilotAccess::EDIT);
        $title = trim($title);
        if ('' === $title) {
            throw new ToolCallException('The title is empty.');
        }
        $cardSet = null === $this->text($collection) ? null : $this->collection($this->cardSetRepository->findOfProject($project), (string) $collection);
        $card = $this->cardFiller->card($project, $title, $cardSet)->setNote($this->text($note))->setDue($this->day($due));
        $this->entityManager->persist($card);
        $this->entityManager->flush();

        return ['id' => $card->getId(), 'url' => $this->url($card)];
    }

    // A step or a comment of a card ticked, or unticked, as its page ticks them, one already in that state left as it is so a call repeated changes nothing
    /**
     * @param int  $card id of the card
     * @param int  $step index of the step or comment, as the card tool gives it
     * @param bool $done false to untick it
     * @param ?int $line number of the step or comment instead of its index (12 for "1772.12")
     *
     * @return array{done: bool}
     */
    public function tickStep(int $card, int $step = -1, bool $done = true, ?int $line = null): array
    {
        $found = $this->served($card, PilotAccess::WORK);
        $step = $this->lineAt($found, $step, $line);
        if (!isset($found->getChecklist()[$step])) {
            throw new ToolCallException(sprintf('The card has no step or comment %d.', $step));
        }
        if ($done !== ($found->getChecklist()[$step]['done'] ?? false)) {
            $this->cardFlow->tick($found, $step);
            $this->entityManager->flush();
        }

        return ['done' => $found->getChecklist()[$step]['done'] ?? false];
    }

    // A comment left at the end of a card, a closed card, done or abandoned, opening again
    /**
     * @param int    $card id of the card
     * @param string $text the comment, 1500 characters at most
     *
     * @return array{index: int}
     */
    public function comment(int $card, string $text): array
    {
        $found = $this->served($card, PilotAccess::WORK);
        if ('' === trim($text)) {
            throw new ToolCallException('The comment is empty.');
        }
        $this->flow(static fn (): Card => $found->addFeedback($text));
        $this->entityManager->flush();

        return ['index' => (int) array_key_last($found->getChecklist())];
    }

    // A card changed: only the fields given, an empty note clearing it, an empty day sending it to the backlog, moved to another space served, then to one of the collections of its space by name
    /**
     * @param int     $card       id of the card
     * @param ?string $title      new title
     * @param ?string $note       new note, empty to clear it
     * @param ?string $due        day it is planned for, as YYYY-MM-DD, empty for the backlog
     * @param ?string $space      slug of the space to move it to
     * @param ?string $collection name of a collection of its space, as pilot_spaces lists them
     * @param ?string $doc        slug or number of a file of its space to attach, empty to detach it
     * @param ?string $sourceUrl  http(s) address of what the card works from, empty to clear it
     * @param ?string $resultUrl  http(s) address of what the card produced, empty to clear it
     *
     * @return array{url: string}
     */
    public function editCard(int $card, ?string $title = null, ?string $note = null, ?string $due = null, ?string $space = null, ?string $collection = null, ?string $doc = null, ?string $sourceUrl = null, ?string $resultUrl = null): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        if (null !== $this->text($title)) {
            $found->setTitle(mb_substr((string) $this->text($title), 0, 500));
        }
        if (null !== $note) {
            $found->setNote($this->text($note));
        }
        if (null !== $due) {
            $found->setDue($this->day($due));
        }
        if (null !== $this->text($space)) {
            $this->move($found, $this->space((string) $space, PilotAccess::EDIT));
        }
        if (null !== $this->text($collection)) {
            $found->setCardSet($this->collection($this->cardSetRepository->findOfProject($found->getProject()), (string) $collection));
        }
        $this->attach($found, $doc, $sourceUrl, $resultUrl);
        $this->entityManager->flush();

        return ['url' => $this->url($found)];
    }

    // The file and the links of a card, only those given, an empty one cleared
    private function attach(Card $card, ?string $doc, ?string $sourceUrl, ?string $resultUrl): void
    {
        if (null !== $doc) {
            $card->setDoc($this->file($card, $doc));
        }
        if (null !== $sourceUrl) {
            $this->kept($sourceUrl, $card->setSourceUrl($sourceUrl)->getSourceUrl());
        }
        if (null !== $resultUrl) {
            $this->kept($resultUrl, $card->setResultUrl($resultUrl)->getResultUrl());
        }
    }

    // Refuses an address the card did not keep whole, rather than clearing or cutting it in silence
    private function kept(string $given, ?string $kept): void
    {
        if ($this->text($given) !== $kept) {
            throw new ToolCallException(\sprintf('"%s" is not an http(s) address of 500 characters at most.', $given));
        }
    }

    // Adds steps before feedback in the named group, reopening closed cards, refused on templated ones
    /**
     * @param int          $card  id of the card
     * @param list<string> $steps texts of the steps, in their order
     * @param ?string      $group name of the group they go in, one of the card's or a new one, empty for none
     *
     * @return array{steps: list<array{index: int, text: string, done: bool, number?: int, group?: string, due?: string}>}
     */
    public function addSteps(int $card, array $steps, ?string $group = null): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        if (!$found->takesStepsByHand()) {
            throw new ToolCallException('The card follows a checklist template: add the steps to its template.');
        }
        $this->flow(static function () use ($found, $steps, $group): void {
            foreach ($steps as $step) {
                $found->addStep((string) $step, $group);
            }
        });
        $this->entityManager->flush();

        return ['steps' => $this->indexed($found->getSteps())];
    }

    // Edits only given parts of a step, turning a comment into a step if asked, refusing unknown actions
    /**
     * @param int                    $card   id of the card
     * @param int                    $step   index of the step, as the card tool gives it
     * @param ?string                $text   new text of the step
     * @param ?string                $action key of a machine action, empty for none
     * @param ?array<string, string> $params values the action asks, by name, replacing those the step had
     * @param ?string                $group  name of the group gathering it with its neighbours, empty for none
     * @param ?string                $due    day it is planned for, as YYYY-MM-DD, empty for none; the card comes up on it on the dashboard
     * @param ?int                   $line   number of the step instead of its index (12 for "1772.12")
     * @param bool                   $toStep true to make the comment named a step, the last one
     *
     * @return array{index: int, text: string, action: ?string, params: array<string, string>, group: ?string, due: ?string}
     */
    public function editStep(int $card, int $step = -1, ?string $text = null, ?string $action = null, ?array $params = null, ?string $group = null, ?string $due = null, ?int $line = null, bool $toStep = false): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        $step = $this->madeStep($found, $this->lineAt($found, $step, $line), $toStep);
        if (!isset($found->getSteps()[$step])) {
            throw new ToolCallException(sprintf('The card has no step %d.', $step));
        }
        if ((null !== $action || null !== $params || null !== $text) && $found->isTemplateStep($step)) {
            throw new ToolCallException('This step comes from the checklist template the card follows: it is changed on the template.');
        }
        if (null !== $action) {
            $this->guardStepAction($action);
            $found->setStepAction($step, $action);
        }
        if (null !== $params) {
            $found->setStepParams($step, array_filter(array_map(strval(...), $params), static fn (string $name): bool => 1 === preg_match(PlanStep::PARAM_NAME, $name), \ARRAY_FILTER_USE_KEY));
        }
        $step = $this->stepTextDayGroup($found, $step, $text, $due, $group);
        $this->entityManager->flush();
        $edited = $found->getChecklist()[$step];

        return ['index' => $step, 'text' => Card::agentText($edited), 'action' => $edited['action'] ?? null, 'params' => $edited['params'] ?? [], 'group' => $edited['g'] ?? null, 'due' => $edited['due'] ?? null];
    }

    // A step or a comment moved before another of its kind, or last, as dragging it does: a step takes the group of the one it goes beside, on a card following a checklist template only the comments move
    /**
     * @param int  $card   id of the card
     * @param int  $step   index of the step or comment, as the card tool gives it
     * @param ?int $line   number of the step or comment instead of its index (12 for "1772.12")
     * @param ?int $before number of the step or comment it goes before, none to put it last
     *
     * @return array{steps: list<string>, comments: list<string>}
     */
    public function moveLine(int $card, int $step = -1, ?int $line = null, ?int $before = null): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        $step = $this->lineAt($found, $step, $line);
        if (!isset($found->getChecklist()[$step])) {
            throw new ToolCallException(sprintf('The card has no step or comment %d.', $step));
        }
        $kind = $found->isFeedback($step) ? $found->getFeedback() : $found->getSteps();
        $target = null === $before ? null : $this->lineAt($found, -1, $before);
        if (null !== $target && !isset($kind[$target])) {
            throw new ToolCallException('A step only goes before a step, a comment before a comment.');
        }
        $this->flow(fn (): Card => $this->placed($found, $step, $target, $kind));
        $this->entityManager->flush();

        return ['steps' => array_values(array_map(Card::agentText(...), $found->getSteps())), 'comments' => array_values(array_map(Card::agentText(...), $found->getFeedback()))];
    }

    // A line placed before another of its kind, or last, a step taking the group of its new neighbour
    /** @param array<int, array{t: string, g?: string}> $kind */
    private function placed(Card $card, int $index, ?int $target, array $kind): Card
    {
        $others = array_values(array_diff(array_keys($kind), [$index]));
        if ([] === $others || $index === $target) {
            return $card;
        }
        $order = $others;
        array_splice($order, null === $target ? \count($order) : (int) array_search($target, $order, true), 0, [$index]);
        if ($card->isFeedback($index)) {
            return $card->reorderFeedback($order);
        }
        $card->expectStepsByHand();
        $kind[$index]['g'] = $kind[$target ?? $others[\count($others) - 1]]['g'] ?? '';

        return $card->reorderSteps($order, array_map(static fn (int $line): string => $kind[$line]['g'] ?? '', $order));
    }

    // A step or a comment deleted with its screenshots, as its bin on the card's page deletes it; a step laid by the checklist template, or one whose run is under way, refused
    /**
     * @param int  $card id of the card
     * @param int  $step index of the step or comment, as the card tool gives it
     * @param ?int $line number of the step or comment instead of its index (12 for "1772.12")
     *
     * @return array{deleted: string}
     */
    public function deleteLine(int $card, int $step = -1, ?int $line = null): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        $step = $this->lineAt($found, $step, $line);
        $deleted = $found->getChecklist()[$step] ?? null;
        if (null === $deleted) {
            throw new ToolCallException(sprintf('The card has no step or comment %d.', $step));
        }
        if ($found->isTemplateStep($step)) {
            throw new ToolCallException('This step comes from the checklist template the card follows: it is removed on the template.');
        }
        if ($found->stepRun($step)?->getStatus()->isActive() ?? false) {
            throw new ToolCallException('The run of this step is under way: cancel it first.');
        }
        $this->cardRemoval->removeLine($found, $step, $this->clock->now());

        return ['deleted' => Card::agentText($deleted)];
    }

    // A group of steps taken apart, its steps kept out of any group, or deleted with its steps and their screenshots, as the buttons of its heading on the card's page do
    /**
     * @param int    $card  id of the card
     * @param string $group name of the group, as the card tool gives it
     * @param bool   $steps true to delete its steps with it, false to keep them out of any group
     *
     * @return array{group: string, steps: list<string>, deleted: bool}
     */
    public function deleteGroup(int $card, string $group, bool $steps = false): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        $texts = array_values(array_map(Card::agentText(...), array_filter($found->getSteps(), static fn (array $step): bool => $group === ($step['g'] ?? null))));
        if ([] === $texts) {
            throw new ToolCallException(sprintf('The card has no group "%s".', $group));
        }
        $this->flow(fn () => $this->cardRemoval->removeGroup($found, $group, $steps, $this->clock->now()));

        return ['group' => $group, 'steps' => $texts, 'deleted' => $steps];
    }

    // A comment made a step when asked, its new index given back, any other line left as it is
    private function madeStep(Card $card, int $index, bool $toStep): int
    {
        if (!$toStep || !$card->isFeedback($index)) {
            return $index;
        }
        $number = $card->getChecklist()[$index]['n'] ?? 0;
        $this->flow(static fn (): Card => $card->feedbackToStep($index));

        return $card->lineIndex($number) ?? $index;
    }

    // A step's text, day and group, those given only, its index given back once its group moved it
    private function stepTextDayGroup(Card $card, int $index, ?string $text, ?string $due, ?string $group): int
    {
        if (null !== $text && '' !== trim($text)) {
            $card->renameStep($index, $text, $this->clock->now());
        }
        if (null !== $due) {
            $card->setStepDue($index, $this->day($due));
        }
        if (null === $group) {
            return $index;
        }
        $number = $card->getChecklist()[$index]['n'] ?? 0;

        return $card->setStepGroup($index, $group)->lineIndex($number) ?? $index;
    }

    // An action a machine declares
    private function guardStepAction(string $action): void
    {
        if ('' !== trim($action) && null === $this->actionRepository->findOneBy(['key' => trim($action)])) {
            throw new ToolCallException(sprintf('No machine declares the action %s.', $action));
        }
    }

    // A card marked done, abandoned (closed without being deleted), or opened again with done false; refused while a machine works on it
    /**
     * @param int  $card      id of the card
     * @param bool $done      false to open it again, a done or abandoned card alike
     * @param bool $abandoned true to abandon it rather than mark it done
     *
     * @return array{status: string}
     */
    public function closeCard(int $card, bool $done = true, bool $abandoned = false): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        $this->flow(fn (): Card => match (true) {
            !$done => $found->markDone(null),
            $abandoned => $this->cardFlow->abandon($found),
            default => $this->cardFlow->complete($found),
        });
        $this->entityManager->flush();

        return ['status' => $found->getStatus()->value];
    }

    // A card started on a new pass as its page does, its steps unticked and its day moved to its next month
    /**
     * @param int $card id of the card
     *
     * @return array{status: string, due: ?string}
     */
    public function relaunchCard(int $card): array
    {
        $found = $this->served($card, PilotAccess::EDIT);
        $this->flow(fn (): Card => $this->stepOrder->refresh($this->cardFlow->relaunch($found)));
        $this->entityManager->flush();

        return ['status' => $found->getStatus()->value, 'due' => $found->getDue()?->format('Y-m-d')];
    }

    // The machine action a step names queued for a machine of its space, after any run already queued; refused while a step it waits for is still to tick
    /**
     * @param int $card id of the card
     * @param int $step index of the step, as the card tool gives it, the step naming an action
     *
     * @return array{run: ?int, status: string}
     */
    public function runStep(int $card, int $step): array
    {
        $found = $this->served($card, PilotAccess::RUN);
        if (null === ($found->getSteps()[$step]['action'] ?? null)) {
            throw new ToolCallException(sprintf('The card has no step %d naming a machine action.', $step));
        }
        $run = $this->flow(fn (): Run => $this->cardFlow->runStep($found, $step));
        $this->entityManager->persist($run);
        $this->entityManager->flush();

        return ['run' => $run->getId(), 'status' => $run->getStatus()->value];
    }

    // Withdraws the given or last run, queued never leaving, held stopping at next sign of life, refused if none
    /**
     * @param int  $card id of the card
     * @param ?int $run  id of the run, as pilot_run_step gives it, the card's last run without one
     *
     * @return array{url: string, run: ?int, status: string, cardStatus: string}
     */
    public function cancelRun(int $card, ?int $run = null): array
    {
        $found = $this->served($card, PilotAccess::RUN);
        $cancelled = $this->flow(fn (): Run => $this->cardFlow->cancel($found, $run));
        $this->entityManager->flush();

        return ['url' => $this->url($found), 'run' => $cancelled->getId(), 'status' => $cancelled->getStatus()->value, 'cardStatus' => $found->getStatus()->value];
    }

    // The queue of the runs waiting for a machine, the first taken first; the runs given, by id, take in that order the places they held, the others keeping theirs
    /**
     * @param list<int> $runs ids of the queued runs put in their new order, none to read the queue only
     *
     * @return list<array{run: ?int, card: ?int, title: string, step: ?string, url: string}>
     */
    public function orderRuns(array $runs = []): array
    {
        $queue = $this->runOrder->reorder($runs);
        $this->entityManager->flush();

        return array_map(fn (Run $run): array => ['run' => $run->getId(), 'card' => $run->getCard()->getId(), 'title' => $run->getCard()->getTitle(), 'step' => $run->getStepText() ?? $run->getAction(), 'url' => $this->url($run->getCard())], $queue);
    }

    // The steps a machine finished over the last days, of a space or of all, the latest first: done, failed or blocked, a run withdrawn left out
    /** @return list<array{run: int, card: int, title: string, space: string, step: string, status: string, message: ?string, finished: string, url: string}> */
    public function finishedRuns(?string $space = null): array
    {
        $project = null !== $space && '' !== trim($space) ? $this->space($space) : null;
        $runs = $this->runRepository->findFinished($this->scope(), $this->clock->now(), $project);

        return array_map(fn (Run $run): array => [
            'run' => (int) $run->getId(),
            'card' => (int) $run->getCard()->getId(),
            'title' => $run->getCard()->getTitle(),
            'space' => $run->getCard()->getProject()->getSlug(),
            'step' => $run->getStepText() ?? (string) $run->getAction(),
            'status' => $run->getStatus()->value,
            'message' => $run->getMessage(),
            'finished' => (string) $run->getFinishedAt()?->format(\DATE_ATOM),
            'url' => $this->url($run->getCard()),
        ], \array_slice($runs, 0, self::LIMIT));
    }

    // A card merged into another one and deleted: its note, steps (ticked ones staying so) and feedback carried over; refused while a machine works on either or past the checklist's ceiling
    /**
     * @param int $card id of the card merged and deleted
     * @param int $into id of the card it is merged into
     *
     * @return array{url: string, steps: list<array{index: int, text: string, done: bool}>}
     */
    public function mergeCards(int $card, int $into): array
    {
        $from = $this->served($card, PilotAccess::DELETE);
        $kept = $this->served($into, PilotAccess::EDIT);
        if ($from === $kept) {
            throw new ToolCallException('A card is not merged into itself.');
        }
        if ([] !== $kept->activeRuns() || [] !== $from->activeRuns()) {
            throw new ToolCallException($this->translator->trans('flow.not_now', [], 'pilot'));
        }

        // A card following a checklist template takes its steps from the template alone
        if (!$kept->takesStepsByHand() && [] !== $from->getSteps()) {
            throw new ToolCallException('The card follows a checklist template: add the steps to its template.');
        }
        $this->flow(static fn (): Card => $kept->absorb($from));
        $this->cardRemoval->remove($from);

        return ['url' => $this->url($kept), 'steps' => $this->indexed($kept->getSteps())];
    }

    // A card deleted for good with its runs and their files; refused while a machine works on it
    /**
     * @param int $card id of the card
     *
     * @return array{deleted: int}
     */
    public function deleteCard(int $card): array
    {
        $found = $this->served($card, PilotAccess::DELETE);
        $this->flow(fn () => $this->cardRemoval->remove($found));

        return ['deleted' => $card];
    }

    // The repository the spaces are found in
    private function projects(): ProjectRepository
    {
        return $this->projectRepository;
    }

    // The account's rights on the piloting
    private function access(): PilotAccess
    {
        return $this->pilotAccess;
    }

    // A card by its id at the level asked: one the account does not see refused as unknown, one it may not change at that level said so
    private function served(int $id, string $level = PilotAccess::VIEW): Card
    {
        $card = $this->cardRepository->find($id);
        if (!$card instanceof Card || !$this->pilotAccess->can($card, PilotAccess::VIEW)) {
            if ($this->reference($id) instanceof Doc) {
                throw new ToolCallException(sprintf('%d is a reference, not a card: write it with pilot_write_doc.', $id));
            }

            throw new ToolCallException(sprintf('No card %d.', $id));
        }
        if (!$this->pilotAccess->can($card, $level)) {
            throw new ToolCallException(sprintf('This account may not do that on card %d.', $id));
        }

        return $card;
    }

    // The reference of a number, when no card has it and the account may open it
    private function reference(int $number): ?Doc
    {
        $doc = null === $this->cardRepository->find($number) ? $this->docRepository->find($number) : null;

        return null !== $doc && $this->pilotAccess->can($doc, PilotAccess::EDIT) ? $doc : null;
    }

    // A gesture of the piloting run, its refusal given back to the agent in the site's words
    private function flow(callable $gesture): mixed
    {
        try {
            return $gesture();
        } catch (FlowException $exception) {
            throw new ToolCallException($exception->reason->trans($this->translator));
        }
    }

    // The card moved to a space served, a card of a plan staying with its plan
    private function move(Card $card, Project $project): void
    {
        if ($project !== $card->getProject() && null !== $card->getPlan()) {
            throw new ToolCallException($this->translator->trans('label.card_move_plan', [], 'pilot'));
        }
        $card->moveTo($project);
    }

    // A file of the card's space by its slug or number, none for an empty one
    private function file(Card $card, string $slug): ?Doc
    {
        if (null === $this->text($slug)) {
            return null;
        }
        $doc = $this->docRepository->findByKey($slug);
        if (!$doc instanceof Doc || $doc->getProject() !== $card->getProject()) {
            throw new ToolCallException(sprintf('No file "%s" in this space.', $slug));
        }

        return $doc;
    }

    // A card in a list: its state and how many of its steps are ticked
    /** @return array{id: ?int, title: string, space: string, collection: ?string, status: string, due: ?string, steps: string} */
    private function summary(Card $card): array
    {
        $steps = $card->getSteps();

        return [
            'id' => $card->getId(),
            'title' => $card->getTitle(),
            'space' => $card->getProject()->getSlug(),
            'collection' => $card->getCardSet()?->getName(),
            'status' => $card->getStatus()->value,
            'due' => $card->getDue()?->format('Y-m-d'),
            'steps' => \count(array_filter($steps, static fn (array $step): bool => $step['done'] ?? false)) . '/' . \count($steps),
        ];
    }

    // Steps with the action they name and the state and message of their last run
    /**
     * @param list<array{index: int, text: string, done: bool}> $steps
     *
     * @return list<array{index: int, text: string, done: bool, action?: string, run?: string, message?: string}>
     */
    private function withRuns(Card $card, array $steps): array
    {
        $checklist = $card->getChecklist();
        $runs = $card->stepRuns();

        return array_map(static fn (array $step): array => array_filter([
            ...$step,
            'action' => $checklist[$step['index']]['action'] ?? null,
            'run' => ($runs[$step['index']] ?? null)?->getStatus()->value,
            'message' => ($runs[$step['index']] ?? null)?->getMessage(),
        ], static fn (mixed $value): bool => null !== $value), $steps);
    }

    // Lines of a checklist with their index in it, their number, a step's group and day when it has them, and the origin of a comment the application left
    /**
     * @param array<int, array{t: string, done?: bool, s?: bool, n?: int, g?: string, due?: string, o?: string, w?: bool}> $lines
     *
     * @return list<array{index: int, text: string, done: bool, number?: int, group?: string, due?: string, origin?: string}>
     */
    private function indexed(array $lines): array
    {
        $indexed = [];
        foreach ($lines as $index => $line) {
            $indexed[] = ['index' => $index, 'text' => Card::agentText($line), 'done' => $line['done'] ?? false] + array_filter(['number' => $line['n'] ?? null, 'group' => $line['g'] ?? null, 'due' => $line['due'] ?? null, 'origin' => $line['o'] ?? null], static fn (mixed $value): bool => null !== $value);
        }

        return $indexed;
    }

    // The index of a line named by its number when one is given, else the index given
    private function lineAt(Card $card, int $step, ?int $line): int
    {
        if (null === $line) {
            return $step;
        }

        return $card->lineIndex($line) ?? throw new ToolCallException(sprintf('The card has no line numbered %d.', $line));
    }

    // A card as an absolute address opening it over its space's page, for the agent to hand it on
    private function url(Card $card): string
    {
        return $this->pilotUrls->shared($card);
    }

    // A day given as YYYY-MM-DD, null without one, anything else refused
    private function day(?string $due): ?\DateTimeImmutable
    {
        if (null === $this->text($due)) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $due));
        if (false === $day || $day->format('Y-m-d') !== trim((string) $due)) {
            throw new ToolCallException(sprintf('The day "%s" is not YYYY-MM-DD.', $due));
        }

        return $day;
    }
}
