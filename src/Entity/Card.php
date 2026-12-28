<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Entity;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\PilotBundle\Enum\CardStatus;
use c975L\PilotBundle\Enum\FeedbackOrigin;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Exception\FlowException;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Service\NumberGenerator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

use function Symfony\Component\Translation\t;

// A card of a project: in the backlog without a date, on the planning with one, a step when it belongs to a plan
#[ORM\Entity(repositoryClass: CardRepository::class)]
#[ORM\Table(name: 'pilot_card')]
#[ORM\Index(columns: ['due'])]
#[ORM\HasLifecycleCallbacks]
class Card implements \Stringable
{
    use ReportedFeedbackTrait;

    // Where the pictures of the cards are kept, from the project's root
    public const string IMAGE_DIRECTORY = 'private/pilot/cards';

    // Where the screenshots of the feedback are kept, from the project's root, each one served by its name alone
    public const string FEEDBACK_IMAGE_DIRECTORY = 'private/pilot/feedback';

    // What a runner takes at most as one parameter, the open feedback handed in one pass
    public const int FEEDBACK_PASS_LENGTH = 2000;

    // Most lines a checklist holds, steps and feedback together, so that no link fills a card without end
    public const int MAX_CHECKLIST = 300;

    // Most screenshots one line holds, a step or a feedback
    public const int MAX_FEEDBACK_IMAGES = 3;

    // Characters of a step or a feedback line, short enough for one pass handed to a machine to take it alone
    public const int LINE_LENGTH = 1500;

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: NumberGenerator::class)]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'cards')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Plan $plan = null;

    // The checklist template the card was laid from outside any plan, whose saved steps it keeps following
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?PlanTemplate $template = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    // Place given by hand inside a backlog or a day, apart from the position that chains a plan
    #[ORM\Column(options: ['default' => 0])]
    private int $rank = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $due = null;

    #[ORM\Column(enumType: CardStatus::class)]
    private CardStatus $status = CardStatus::Ready;

    // Sub-steps ticked one by one: text, the group gathering it with its neighbours, done and the day it was, what a step spends of a credit (its key, the amount, whether it is a guess), the machine action a step leaves for once the one before is ticked; the feedback (a fix, an idea, the file name of a screenshot, why the machine left it open) after the steps
    /** @var list<array{t: string, done?: bool, doneAt?: string, doneBy?: string, cost?: array{credit: string, amount: int, guess?: bool}, action?: string, params?: array<string, string>, after?: list<string>, feedback?: bool, g?: string, img?: string|list<string>, r?: string, s?: bool, n?: int, due?: string, o?: string, k?: string, w?: bool, c?: bool}> */
    #[ORM\Column(type: Types::JSON)]
    private array $checklist = [];

    // The last number given to a line of the checklist, a number left by a removed line never given again, so a line is named by it ("1772.12") whatever its place
    #[ORM\Column(options: ['default' => 0])]
    private int $lineSeq = 0;

    // The nearest day among its open steps, the card brought up on it on the dashboard without being dated itself
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $stepDue = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Doc $doc = null;

    // Who an answer is awaited from (a company, a person), the card waiting on them until it is cleared
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $waitingOn = null;

    // Where the card's work comes from (a reply, a page) and where its result lives once done, plain http(s) links only
    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $sourceUrl = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $resultUrl = null;

    // The collection of its space the card belongs to, none for a card of the space itself
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?CardSet $cardSet = null;

    // The day it was closed, done or abandoned
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $doneAt = null;

    // File name of its picture (a sheet's portrait), kept under IMAGE_DIRECTORY
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $image = null;

    // Project and id of the card in the source it was imported from ("catalog:item-1"), so a second import updates instead of duplicating
    #[ORM\Column(length: 100, unique: true, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $sourceId = null;

    // The members the card is given to, the only cards a guest of its space sees
    /** @var Collection<int, UserInterface> */
    #[ORM\ManyToMany(targetEntity: UserInterface::class)]
    #[ORM\JoinTable(name: 'pilot_card_assignee')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'user_id', onDelete: 'CASCADE')]
    private Collection $assignees;

    /** @var Collection<int, Run> */
    #[ORM\OneToMany(targetEntity: Run::class, mappedBy: 'card', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $runs;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Project $project,
        #[ORM\Column(length: 500)]
        #[Assert\Length(max: 500)]
        private string $title,
    ) {
        $this->runs = new ArrayCollection();
        $this->assignees = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    // Moves the card to another space, out of its collection, leaving behind a file of the space it leaves
    public function moveTo(Project $project): static
    {
        $this->project = $project;
        $this->cardSet = null;
        if (null !== $this->doc?->getProject() && $this->doc->getProject() !== $project) {
            $this->doc = null;
        }

        return $this;
    }

    public function getProject(): Project
    {
        return $this->project;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    // The title on one line, its line breaks pasted in turned to spaces, cut to the length of its column
    public function setTitle(string $title): static
    {
        $this->title = mb_substr((string) preg_replace('/\s*\R\s*/u', ' ', $title), 0, 500);

        return $this;
    }

    public function getPlan(): ?Plan
    {
        return $this->plan;
    }

    /** @return Collection<int, UserInterface> */
    public function getAssignees(): Collection
    {
        return $this->assignees;
    }

    // Gives the card to a member, once
    public function addAssignee(UserInterface $user): static
    {
        if (!$this->assignees->contains($user)) {
            $this->assignees->add($user);
        }

        return $this;
    }

    public function removeAssignee(UserInterface $user): static
    {
        $this->assignees->removeElement($user);

        return $this;
    }

    public function isAssignedTo(UserInterface $user): bool
    {
        return $this->assignees->contains($user);
    }

    // Makes the card follow a checklist template outside any plan, or none
    public function follow(?PlanTemplate $template): static
    {
        $this->template = $template;

        return $this;
    }

    // The template the card comes from: its plan's, otherwise the checklist one it was laid from
    public function getTemplate(): ?PlanTemplate
    {
        return $this->plan?->getTemplate() ?? $this->template;
    }

    // Whether the card was laid from a template, its own or its plan's, told without reading either
    public function isFromTemplate(): bool
    {
        return null !== $this->template || null !== $this->plan;
    }

    // Whether every step is ticked while the card stays open, kept as the reference of what it holds or for what comes next
    public function isKeptOpen(): bool
    {
        $steps = $this->getSteps();

        return !$this->status->isClosed() && [] !== $steps && [] === array_filter($steps, static fn (array $step): bool => !($step['done'] ?? false));
    }

    // The tint of its dialog: grey once done or every step ticked, pale brick once abandoned, its space's colour otherwise
    public function getTint(): string
    {
        return match (true) {
            $this->isDone() => 'done',
            $this->isAbandoned() => 'abandoned',
            $this->isKeptOpen() => 'kept',
            default => 'open',
        };
    }

    // Whether steps may be added to it by hand, a card following a checklist template taking its steps from it alone
    public function takesStepsByHand(): bool
    {
        return null === $this->getTemplate();
    }

    // Refuses a card following a checklist template, with the reason to show
    public function expectStepsByHand(): void
    {
        if (!$this->takesStepsByHand()) {
            throw new FlowException(t('flow.template_steps', [], 'pilot'));
        }
    }

    // Whether a step was laid by the checklist template the card follows: its text, machine action and parameters are then set on the template, never on the card
    public function isTemplateStep(int $index): bool
    {
        $step = $this->checklist[$index] ?? null;
        $template = $this->getTemplate();
        if (null === $step || null === $template || $this->isFeedback($index)) {
            return false;
        }

        $key = self::stepKey($step);

        return [] !== array_filter($template->getSteps(), static fn (array $laid): bool => self::keyFits(self::stepKey(['t' => $laid['title'], 'action' => $laid['action'] ?? '', 'params' => $laid['params'] ?? []]), $key));
    }

    // Whether the card is done
    public function isDone(): bool
    {
        return CardStatus::Done === $this->status;
    }

    // Whether the card is abandoned, closed without being deleted
    public function isAbandoned(): bool
    {
        return CardStatus::Abandoned === $this->status;
    }

    // Whether the card is closed, done or abandoned
    public function isClosed(): bool
    {
        return $this->status->isClosed();
    }

    // Places the card in a plan, at a position from 1
    public function placeIn(Plan $plan, int $position): static
    {
        $this->plan = $plan;
        $this->position = $position;
        $plan->addCard($this);

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getRank(): int
    {
        return $this->rank;
    }

    public function setRank(int $rank): static
    {
        $this->rank = $rank;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }

    public function getDue(): ?\DateTimeImmutable
    {
        return $this->due;
    }

    public function setDue(?\DateTimeImmutable $due): static
    {
        $this->due = $due;

        return $this;
    }

    // In the backlog as long as it has no date
    public function isInBacklog(): bool
    {
        return null === $this->due && !$this->status->isClosed();
    }

    public function getStatus(): CardStatus
    {
        return $this->status;
    }

    public function setStatus(CardStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return list<array{t: string, done?: bool, doneAt?: string, doneBy?: string, cost?: array{credit: string, amount: int, guess?: bool}, action?: string, params?: array<string, string>, after?: list<string>, feedback?: bool, g?: string, img?: string|list<string>, r?: string, s?: bool, n?: int, due?: string, o?: string, k?: string, w?: bool, c?: bool}>
     */
    public function getChecklist(): array
    {
        return $this->checklist;
    }

    /**
     * @param list<array{t: string, done?: bool, doneAt?: string, doneBy?: string, cost?: array{credit: string, amount: int, guess?: bool}, action?: string, params?: array<string, string>, after?: list<string>, feedback?: bool, g?: string, img?: string|list<string>, r?: string, s?: bool, n?: int, due?: string, o?: string, k?: string, w?: bool, c?: bool}> $checklist
     */
    public function setChecklist(array $checklist): static
    {
        $this->checklist = $checklist;

        return $this->settle();
    }

    // Lines written before they were numbered get their number once read, kept by the next change of the card
    #[ORM\PostLoad]
    public function numberLines(): void
    {
        $this->settle();
    }

    // Every line numbered after the last number given, and the nearest day of the open steps kept apart for the dashboard
    private function settle(): static
    {
        $this->lineSeq = max([$this->lineSeq, ...array_map(static fn (array $line): int => $line['n'] ?? 0, $this->checklist)]);
        foreach ($this->checklist as $index => $line) {
            if (!isset($line['n'])) {
                $this->checklist[$index]['n'] = ++$this->lineSeq;
            }
        }
        $days = array_filter(array_map(static fn (array $step): ?string => ($step['done'] ?? false) ? null : $step['due'] ?? null, $this->getSteps()));
        $day = [] === $days ? null : min($days);
        if ($day !== $this->stepDue?->format('Y-m-d')) {
            $this->stepDue = null === $day ? null : new \DateTimeImmutable($day);
        }

        return $this;
    }

    // The index of the line holding a number, null when none does
    public function lineIndex(int $number): ?int
    {
        foreach ($this->checklist as $index => $line) {
            if ($number === ($line['n'] ?? null)) {
                return $index;
            }
        }

        return null;
    }

    public function getStepDue(): ?\DateTimeImmutable
    {
        return $this->stepDue;
    }

    // The day the card comes up on: its own, or the nearest of its open steps when sooner
    public function getPlannedDay(): ?\DateTimeImmutable
    {
        if (null === $this->due || (null !== $this->stepDue && $this->stepDue < $this->due)) {
            return $this->stepDue;
        }

        return $this->due;
    }

    // The open step dated the nearest, the one the card comes up for when it is sooner than the card's own day
    /** @return ?array{t: string, due: string} */
    public function getDatedStep(): ?array
    {
        $day = $this->stepDue?->format('Y-m-d');
        if (null === $day || $this->getPlannedDay() !== $this->stepDue) {
            return null;
        }
        foreach ($this->getSteps() as $step) {
            if (!($step['done'] ?? false) && $day === ($step['due'] ?? null)) {
                return ['t' => $step['t'], 'due' => $day];
            }
        }

        return null;
    }

    // A step given a day, or none, a feedback changing nothing
    public function setStepDue(int $index, ?\DateTimeImmutable $day): static
    {
        if (!isset($this->checklist[$index]) || $this->isFeedback($index)) {
            return $this;
        }
        unset($this->checklist[$index]['due']);
        if (null !== $day) {
            $this->checklist[$index]['due'] = $day->format('Y-m-d');
        }

        return $this->settle();
    }

    // A step put in a group of the card's, joining the last step already in it, or out of any when emptied; a step of the card's template, or a feedback, changing nothing
    public function setStepGroup(int $index, ?string $group): static
    {
        if (!isset($this->checklist[$index]) || $this->isFeedback($index) || $this->isTemplateStep($index)) {
            return $this;
        }
        $group = $this->groupStep($index, (string) $group);
        if ('' === $group) {
            return $this;
        }
        $others = array_values(array_diff(array_keys(array_filter($this->getSteps(), static fn (array $step): bool => $group === ($step['g'] ?? null))), [$index]));
        if ([] === $others || \in_array($index + 1, $others, true) || \in_array($index - 1, $others, true)) {
            return $this;
        }
        $last = max($others);
        $order = array_values(array_diff(array_keys($this->getSteps()), [$index]));
        array_splice($order, (int) array_search($last, $order, true) + 1, 0, [$index]);

        return $this->reorderSteps($order);
    }

    // The step taken into the group named, trimmed and cut to its length, or out of any when empty; the name kept given back
    private function groupStep(int $index, string $group): string
    {
        $group = mb_substr(trim($group), 0, 100);
        unset($this->checklist[$index]['g']);
        if ('' !== $group) {
            $this->checklist[$index]['g'] = $group;
        }

        return $group;
    }

    // A group of steps taken apart, its steps left out of any group, or removed with its steps and their screenshots, never while one of their runs is under way; refused on a card following a checklist template, which takes its steps from it alone
    public function removeStepGroup(string $group, bool $withSteps, \DateTimeImmutable $now): static
    {
        $this->expectStepsByHand();
        $members = array_keys(array_filter($this->getSteps(), static fn (array $step): bool => $group === ($step['g'] ?? null)));
        if (!$withSteps) {
            foreach ($members as $index) {
                unset($this->checklist[$index]['g']);
            }

            return $this;
        }
        if ([] !== array_filter($members, fn (int $index): bool => $this->stepRun($index)?->getStatus()->isActive() ?? false)) {
            throw new FlowException(t('flow.group_running', [], 'pilot'));
        }
        $kept = array_diff_key($this->checklist, array_flip($members));

        return [] === $members ? $this : $this->restep(array_values($kept), array_keys($kept), $now);
    }

    // A feedback turned into a step, the last one, its screenshots kept; refused on one waiting to be accepted, and on a card following a checklist template, which takes its steps from it alone
    public function feedbackToStep(int $index): static
    {
        if (!$this->isFeedback($index)) {
            return $this;
        }
        $this->expectStepsByHand();
        if (self::isUnaccepted($this->checklist[$index])) {
            throw new FlowException(t('flow.feedback_unaccepted', [], 'pilot'));
        }
        $shots = self::shots($this->checklist[$index]);
        unset($this->checklist[$index]['feedback'], $this->checklist[$index]['r'], $this->checklist[$index]['img']);
        if ([] !== $shots) {
            $this->checklist[$index]['img'] = $shots;
        }
        $steps = array_values(array_diff(array_keys($this->getSteps()), [$index]));

        return $this->reorderSteps([...$steps, $index]);
    }

    // Adds a step after the last one, before the feedback, in the group named if any (joining its last step, or starting it), an empty text adding nothing, a full checklist refusing it, as does a card following a checklist template, which takes its steps from it alone; a done card opens again
    public function addStep(string $text, ?string $group = null): static
    {
        $text = self::line($text);
        if ('' === $text) {
            return $this;
        }
        $this->expectStepsByHand();
        self::expectRoom(\count($this->checklist) + 1);
        $at = array_key_first($this->getFeedback()) ?? \count($this->checklist);
        array_splice($this->checklist, $at, 0, [['t' => $text]]);
        foreach ($this->runs as $run) {
            if (null !== $run->getStep() && $run->getStep() >= $at) {
                $run->moveToStep($run->getStep() + 1);
            }
        }
        if (null !== $group) {
            $this->setStepGroup($at, $group);
        }

        return $this->settle()->reopen();
    }

    // Adds a feedback at the end (a fix, an idea), an empty text adding nothing, a full checklist refusing it; a done card opens again
    public function addFeedback(string $text): static
    {
        $text = self::line($text);
        if ('' === $text) {
            return $this;
        }
        self::expectRoom(\count($this->checklist) + 1);
        $this->checklist[] = ['t' => $text, 'feedback' => true];

        return $this->settle()->reopen();
    }

    // A line's text on one line, its breaks made spaces as a title's are, so it stays one item of the card's markdown, cut to LINE_LENGTH
    private static function line(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s*\R\s*/u', ' ', $text)), 0, self::LINE_LENGTH);
    }

    // Refuses a checklist of more lines than MAX_CHECKLIST, with the reason to show
    public static function expectRoom(int $lines): void
    {
        if ($lines > self::MAX_CHECKLIST) {
            throw new FlowException(t('flow.checklist_full', ['%max%' => self::MAX_CHECKLIST], 'pilot'));
        }
    }

    public function isFeedback(int $index): bool
    {
        return $this->checklist[$index]['feedback'] ?? false;
    }

    // The steps of the checklist, the feedback left out, by their index in it
    /** @return array<int, array{t: string, done?: bool, doneAt?: string, doneBy?: string, cost?: array{credit: string, amount: int, guess?: bool}, action?: string, params?: array<string, string>, after?: list<string>, feedback?: bool, g?: string, img?: string|list<string>, r?: string, s?: bool, n?: int, due?: string, o?: string, k?: string, w?: bool, c?: bool}> */
    public function getSteps(): array
    {
        return array_filter($this->checklist, static fn (array $step): bool => !($step['feedback'] ?? false));
    }

    // The steps gathered as they follow each other: each run of steps of one group, not cut by a step out of any group, then the steps out of any group together in a last run without a name, cut into its parts; on a card following a checklist template, whose steps wait for the one before, those out of any group keep their place in runs without a name and none is folded, its ticked steps staying in sight
    /** @return list<array{group: ?string, steps: array<int, array{t: string, done?: bool, g?: string}>, parts: list<array{folded: bool, steps: array<int, array{t: string, done?: bool, g?: string}>}>}> */
    public function getStepGroups(): array
    {
        $groups = [];
        $ungrouped = [];
        $last = false;
        $byHand = $this->takesStepsByHand();
        foreach ($this->getSteps() as $index => $step) {
            $group = $step['g'] ?? null;
            if ($byHand && null === $group) {
                $ungrouped[$index] = $step;
                continue;
            }
            if ($group !== $last) {
                $groups[] = ['group' => $group, 'steps' => []];
                $last = $group;
            }
            $groups[\count($groups) - 1]['steps'][$index] = $step;
        }
        if ([] !== $ungrouped) {
            $groups[] = ['group' => null, 'steps' => $ungrouped];
        }

        return array_map(static fn (array $group): array => $group + ['parts' => self::stepParts($group['steps'], $byHand)], $groups);
    }

    // Steps in their order, cut where they change between ticked and open: the run of several ticked opening the steps folded when folding is asked, any other ticked one left in its place among the others
    /**
     * @param array<int, array{t: string, done?: bool, g?: string}> $steps
     *
     * @return list<array{folded: bool, steps: array<int, array{t: string, done?: bool, g?: string}>}>
     */
    private static function stepParts(array $steps, bool $fold): array
    {
        $parts = [];
        $last = null;
        foreach ($steps as $index => $step) {
            $done = $step['done'] ?? false;
            if ($done !== $last) {
                $parts[] = ['folded' => $done, 'steps' => []];
                $last = $done;
            }
            $parts[\count($parts) - 1]['steps'][$index] = $step;
        }

        // Only the ticked steps the list starts with are folded, a lone one or one further down staying in its place, joined to its open neighbours
        $merged = [];
        foreach ($parts as $part) {
            $part['folded'] = $fold && $part['folded'] && [] === $merged && \count($part['steps']) > 1;
            $previous = \count($merged) - 1;
            if (!$part['folded'] && $previous >= 0 && !$merged[$previous]['folded']) {
                $merged[$previous]['steps'] += $part['steps'];
                continue;
            }
            $merged[] = $part;
        }

        return $merged;
    }

    // The screenshots of a line, a step or a feedback, replaced by those given, kept to MAX_FEEDBACK_IMAGES, none taking the key off; the files left being removed by whoever replaced them
    /** @param list<string> $names */
    public function setFeedbackImages(int $index, array $names): static
    {
        if (!isset($this->checklist[$index])) {
            return $this;
        }
        unset($this->checklist[$index]['img']);
        $names = \array_slice(array_values(array_unique($names)), 0, self::MAX_FEEDBACK_IMAGES);
        if ([] !== $names) {
            $this->checklist[$index]['img'] = $names;
        }

        return $this;
    }

    // A screenshot added to a line, refused once it holds MAX_FEEDBACK_IMAGES
    public function addFeedbackImage(int $index, string $name): static
    {
        $this->expectImageRoom($index);

        return $this->setFeedbackImages($index, [...self::shots($this->checklist[$index] ?? []), $name]);
    }

    // A screenshot taken off a line by its name, the others kept in their order
    public function removeFeedbackImage(int $index, string $name): static
    {
        return $this->setFeedbackImages($index, array_values(array_diff(self::shots($this->checklist[$index] ?? []), [$name])));
    }

    // How many more screenshots a line may take before it holds MAX_FEEDBACK_IMAGES
    public function imageRoom(int $index): int
    {
        return max(0, self::MAX_FEEDBACK_IMAGES - \count(self::shots($this->checklist[$index] ?? [])));
    }

    // Refuses one more screenshot on a line already holding MAX_FEEDBACK_IMAGES, with the reason to show
    public function expectImageRoom(int $index): void
    {
        if (0 === $this->imageRoom($index)) {
            throw new FlowException(t('flow.feedback_images_full', ['%max%' => self::MAX_FEEDBACK_IMAGES], 'pilot'));
        }
    }

    // The screenshots of a line as a list, a single name kept before several were allowed read as one
    /**
     * @param array{img?: string|list<string>} $step
     *
     * @return list<string>
     */
    private static function shots(array $step): array
    {
        return array_values(array_filter((array) ($step['img'] ?? []), static fn (string $name): bool => '' !== $name));
    }

    // Why the machine left a feedback open, shown under it, or none once handled; a step changes nothing
    public function setFeedbackReason(int $index, ?string $reason): static
    {
        if (!$this->isFeedback($index)) {
            return $this;
        }
        unset($this->checklist[$index]['r']);
        if ('' !== trim((string) $reason)) {
            $this->checklist[$index]['r'] = mb_substr(trim((string) $reason), 0, 255);
        }

        return $this;
    }

    // File names of the screenshots its lines hold, steps and feedback
    /** @return list<string> */
    public function getFeedbackImages(): array
    {
        return array_merge(...array_map(self::shots(...), $this->checklist));
    }

    // The feedback of the checklist, by its index in it, its screenshots always a list
    /** @return array<int, array{t: string, done?: bool, doneAt?: string, doneBy?: string, cost?: array{credit: string, amount: int, guess?: bool}, action?: string, params?: array<string, string>, after?: list<string>, feedback?: bool, g?: string, img?: list<string>, r?: string, s?: bool, n?: int, due?: string, o?: string, k?: string, w?: bool, c?: bool}> */
    public function getFeedback(): array
    {
        $feedback = array_filter($this->checklist, static fn (array $step): bool => $step['feedback'] ?? false);

        return array_map(static function (array $step): array {
            $shots = self::shots($step);
            unset($step['img']);

            return [] === $shots ? $step : $step + ['img' => $shots];
        }, $feedback);
    }

    // The feedback cut where it changes between ticked and open, the run of ticked lines it starts with folded
    /** @return list<array{folded: bool, steps: array<int, array{t: string, done?: bool, g?: string, img?: list<string>}>}> */
    public function getFeedbackParts(): array
    {
        return self::stepParts($this->getFeedback(), true);
    }

    // The feedback a machine can be handed: open, and accepted when its words come from outside; of one origin when given
    /** @return list<array{t: string, o?: string, w?: bool, ...}> */
    private function openFeedback(?FeedbackOrigin $origin = null): array
    {
        return array_values(array_filter(
            $this->getFeedback(),
            static fn (array $line): bool => !($line['done'] ?? false) && !self::isUnaccepted($line) && (null === $origin || $origin->value === ($line['o'] ?? null)),
        ));
    }

    // How many feedback lines a machine can be handed
    public function getFeedbackReady(): int
    {
        return \count($this->openFeedback());
    }

    // The open feedback handed to a machine in one pass, of one origin when given, numbered one per line, whole lines only within what a runner takes as one parameter, the rest waiting for the next pass
    /** @return list<string> */
    public function feedbackToHand(?FeedbackOrigin $origin = null): array
    {
        $lines = [];
        $length = 0;
        foreach ($this->openFeedback($origin) as $feedback) {
            $line = (\count($lines) + 1) . '. ' . self::agentText($feedback);
            if ($length + mb_strlen($line) > self::FEEDBACK_PASS_LENGTH) {
                break;
            }
            $lines[] = $line;
            $length += mb_strlen($line) + 1;
        }

        return $lines;
    }

    // How many open feedback lines wait for a pass after the next one, too long to go with it
    public function getFeedbackHeldOver(): int
    {
        return $this->getFeedbackReady() - \count($this->feedbackToHand());
    }

    // A closed card, done or abandoned, opened again once one of its boxes is to tick
    private function reopen(): static
    {
        if ($this->status->isClosed() && [] !== array_filter($this->checklist, static fn (array $step): bool => !($step['done'] ?? false))) {
            $this->markDone(null);
        }

        return $this;
    }

    // Rewrites the text of a step, keeping what it spends, names and whether it is done; an empty text removes it, its run under way withdrawn
    public function renameStep(int $index, string $text, \DateTimeImmutable $now): static
    {
        // A step laid by the checklist template the card follows is written, and removed, on the template alone
        if (!isset($this->checklist[$index]) || $this->isTemplateStep($index)) {
            return $this;
        }
        $text = self::line($text);
        if ('' === $text) {
            $steps = $this->checklist;
            unset($steps[$index]);

            return $this->restep(array_values($steps), array_keys($steps), $now);
        }
        $before = self::stepKey($this->checklist[$index]);
        // The mark of a line once written through a shared link, which no longer exists
        unset($this->checklist[$index]['s']);
        $this->checklist[$index]['t'] = $text;
        $this->renameNeed($before, self::stepKey($this->checklist[$index]));

        return $this;
    }

    // A step known by its machine action and the values it gives it, so that one action run with other values is another step, or by its text when it names none
    /** @param array{t: string, action?: string, params?: array<string, string>} $step */
    public static function stepKey(array $step): string
    {
        if ('' === ($step['action'] ?? '')) {
            return 'text:' . $step['t'];
        }
        $params = $step['params'] ?? [];
        ksort($params);

        return 'action:' . $step['action'] . ([] === $params ? '' : '?' . implode('&', array_map(static fn (string $name, string $value): string => $name . '=' . $value, array_keys($params), $params)));
    }

    // Whether a key naming an action without values names a step of that action given values, as a template step giving none to the step a card filled
    public static function keyWithValues(string $bare, string $key): bool
    {
        return str_starts_with($bare, 'action:') && !str_contains($bare, '?') && str_starts_with($key, $bare . '?');
    }

    // Index of the step a key names among the keys of a card's steps, a key written before the values counted naming the first step of its action, false when none
    /** @param list<string> $keys */
    public static function stepByKey(string $key, array $keys): int | false
    {
        $index = array_search($key, $keys, true);
        if (false !== $index) {
            return $index;
        }
        foreach ($keys as $position => $candidate) {
            if (self::keyWithValues($key, $candidate)) {
                return $position;
            }
        }

        return false;
    }

    // Whether a step's key is the one a template step's key names, each {variable} of the template's standing for any words
    public static function keyFits(string $templateKey, string $key): bool
    {
        if ($templateKey === $key) {
            return true;
        }
        $pattern = '/^' . preg_replace('/\\\\\{\w+\\\\\}/', '.+', preg_quote($templateKey, '/')) . '$/su';

        return (1 === preg_match('/\{\w+\}/', $templateKey) && 1 === preg_match($pattern, $key)) || self::keyWithValues($templateKey, $key);
    }

    // Indices of the steps a step waits for: those its "after" names by their key, or, on a card following a template, the step before when it names none; a step of a card taking its steps by hand and a feedback wait for nothing
    /** @return list<int> */
    public function stepNeeds(int $index): array
    {
        if (!isset($this->checklist[$index]) || $this->isFeedback($index) || (!isset($this->checklist[$index]['after']) && $this->takesStepsByHand())) {
            return [];
        }
        if (!isset($this->checklist[$index]['after'])) {
            $before = array_filter(array_keys($this->getSteps()), static fn (int $step): bool => $step < $index);

            return [] === $before ? [] : [max($before)];
        }
        $keys = array_map(self::stepKey(...), $this->checklist);

        return array_values(array_filter(array_map(static fn (string $key): int | false => self::stepByKey($key, $keys), $this->checklist[$index]['after']), static fn (int | false $need): bool => false !== $need && $need !== $index));
    }

    // Texts of the steps a step still waits for, not ticked yet
    /** @return list<string> */
    public function stepAwaits(int $index): array
    {
        return array_values(array_map(fn (int $need): string => $this->checklist[$need]['t'], array_filter($this->stepNeeds($index), fn (int $need): bool => !($this->checklist[$need]['done'] ?? false))));
    }

    // Whether a step still waits for one of the steps it needs to be ticked
    public function isStepWaiting(int $index): bool
    {
        return [] !== $this->stepAwaits($index);
    }

    // Indices of the steps not ticked yet a step waits for, those they wait for in turn included, in the checklist's order
    /** @return list<int> */
    public function stepAwaitsAll(int $index): array
    {
        $found = [];
        $todo = [$index];
        while ([] !== $todo) {
            foreach ($this->stepNeeds((int) array_pop($todo)) as $need) {
                if ($need !== $index && !isset($found[$need]) && !($this->checklist[$need]['done'] ?? false)) {
                    $found[$need] = $need;
                    $todo[] = $need;
                }
            }
        }
        sort($found);

        return $found;
    }

    // What a step not ticked yet spends of a credit, none for a ticked step or a cost missing its credit or amount, as an import may write it
    /**
     * @param array<string, mixed> $step
     *
     * @return ?array{credit: string, amount: int}
     */
    public static function stepCost(array $step): ?array
    {
        $credit = $step['cost']['credit'] ?? null;
        $amount = $step['cost']['amount'] ?? null;

        return \is_string($credit) && \is_int($amount) && !($step['done'] ?? false) ? ['credit' => $credit, 'amount' => $amount] : null;
    }

    // A step renamed stays the one the others wait for
    private function renameNeed(string $before, string $after): void
    {
        foreach ($this->checklist as $index => $step) {
            if (isset($step['after'])) {
                $this->checklist[$index]['after'] = array_map(static fn (string $key): string => $before === $key ? $after : $key, $step['after']);
            }
        }
    }

    // Puts the steps in a new order, given as their current indices, the feedback left out of it kept after, each step taking the group given beside it when groups are given for all (dropped in another group's list), a step of the card's template keeping its own; the runs follow the step they do; anything but a full reordering is ignored
    /**
     * @param list<int>    $order
     * @param list<string> $groups
     */
    public function reorderSteps(array $order, array $groups = []): static
    {
        $regroup = [] !== $groups && \count($groups) === \count($order) ? array_combine($order, $groups) : [];
        $order = [...$order, ...array_values(array_diff(array_keys($this->getFeedback()), $order))];
        $indices = array_keys($this->checklist);
        $sorted = $order;
        sort($sorted);
        if ($sorted !== $indices) {
            return $this;
        }
        foreach ($regroup as $index => $group) {
            if (!$this->isFeedback($index) && !$this->isTemplateStep($index)) {
                $this->groupStep($index, $group);
            }
        }
        $this->checklist = array_map(fn (int $index): array => $this->checklist[$index], $order);
        $moved = array_flip($order);
        foreach ($this->runs as $run) {
            if (null !== $run->getStep()) {
                $run->moveToStep($moved[$run->getStep()] ?? $run->getStep());
            }
        }

        return $this;
    }

    // Puts the feedback in a new order, given as its current indices, the steps kept before it, on a card following a checklist template too; anything but feedback ignored
    /** @param list<int> $order */
    public function reorderFeedback(array $order): static
    {
        return $this->reorderSteps([...array_keys($this->getSteps()), ...$order]);
    }

    // Lays new steps, each given with the index it had or null for a new one; the runs follow their step, one whose step left leaving it (withdrawn while under way), the card back to do once nothing runs or once a done one gets a box to tick
    /**
     * @param list<array{t: string, done?: bool, doneAt?: string, doneBy?: string, cost?: array{credit: string, amount: int, guess?: bool}, action?: string, params?: array<string, string>, after?: list<string>, feedback?: bool, g?: string, img?: string|list<string>, r?: string, s?: bool, n?: int, due?: string, o?: string, k?: string, w?: bool, c?: bool}> $steps
     * @param list<?int>                                                                                                                                                                                                                                                                                                                                             $from
     */
    public function restep(array $steps, array $from, \DateTimeImmutable $now): static
    {
        $moved = array_flip(array_filter($from, static fn (?int $index): bool => null !== $index));
        foreach ($this->runs as $run) {
            $step = $run->getStep();
            if (null !== $step && isset($moved[$step])) {
                $run->moveToStep($moved[$step]);
            } elseif (null !== $step) {
                $run->leaveStep($now);
            }
        }
        $this->checklist = $steps;
        if (CardStatus::Running === $this->status && [] === $this->activeRuns()) {
            $this->status = CardStatus::Ready;
        }

        return $this->settle()->reopen();
    }

    // Machine action a step hands the card to, none when empty; its parameters go with the action they were given for
    public function setStepAction(int $index, ?string $action): static
    {
        if (!isset($this->checklist[$index])) {
            return $this;
        }
        $action = '' === trim((string) $action) ? null : mb_substr(trim((string) $action), 0, 64);
        $step = $this->checklist[$index];

        // A step laid by the checklist template the card follows takes its action from the template alone
        if ($this->isTemplateStep($index)) {
            return $this;
        }
        if ($action === ($step['action'] ?? null)) {
            return $this;
        }
        unset($step['action'], $step['params']);
        if (null !== $action) {
            $step['action'] = $action;
        }
        $this->checklist[$index] = $step;

        return $this;
    }

    // Parameters of the action a step names, replaced as a whole, each value cut to what a runner takes, none kept on a step naming no action
    /** @param array<string, string> $params */
    public function setStepParams(int $index, array $params): static
    {
        if (!isset($this->checklist[$index]['action']) || $this->isTemplateStep($index)) {
            return $this;
        }
        $step = $this->checklist[$index];
        unset($step['params']);
        if ([] !== $params) {
            $step['params'] = array_map(static fn (string $value): string => mb_substr($value, 0, self::FEEDBACK_PASS_LENGTH), $params);
        }
        $before = self::stepKey($this->checklist[$index]);
        $this->checklist[$index] = $step;

        // The values being part of the step's key, the steps waiting for it keep naming it
        $this->renameNeed($before, self::stepKey($step));

        return $this;
    }

    // Ticks a step of the checklist at a moment, kept to the minute, with who ticked it, or unticks it, a done card opening again; an index out of the list changes nothing
    public function toggleStep(int $index, \DateTimeImmutable $day, ?string $by = null): static
    {
        if (!isset($this->checklist[$index])) {
            return $this;
        }
        $step = $this->checklist[$index];
        if ($step['done'] ?? false) {
            unset($step['done'], $step['doneAt'], $step['doneBy']);
        } else {
            $step['done'] = true;
            $step['doneAt'] = $day->format('Y-m-d H:i');
            if (null !== $by && '' !== $by) {
                $step['doneBy'] = $by;
            }
        }
        $this->checklist[$index] = $step;

        return $this->settle()->reopen();
    }

    public function getDoc(): ?Doc
    {
        return $this->doc;
    }

    public function setDoc(?Doc $doc): static
    {
        $this->doc = $doc;

        return $this;
    }

    public function getWaitingOn(): ?string
    {
        return $this->waitingOn;
    }

    // Sets who an answer is awaited from, an empty value ending the wait
    public function setWaitingOn(?string $waitingOn): static
    {
        $waitingOn = null === $waitingOn ? '' : trim($waitingOn);
        $this->waitingOn = '' === $waitingOn ? null : mb_substr($waitingOn, 0, 100);

        return $this;
    }

    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function setSourceUrl(?string $url): static
    {
        $this->sourceUrl = self::link($url);

        return $this;
    }

    public function getResultUrl(): ?string
    {
        return $this->resultUrl;
    }

    public function setResultUrl(?string $url): static
    {
        $this->resultUrl = self::link($url);

        return $this;
    }

    // A link kept only when it is a plain http(s) address, anything else (empty, javascript:, a path) dropping it
    private static function link(?string $url): ?string
    {
        $url = trim((string) $url);

        return 1 === preg_match('~^https?://[^\s<>"]+$~i', $url) ? mb_substr($url, 0, 500) : null;
    }

    public function getCardSet(): ?CardSet
    {
        return $this->cardSet;
    }

    // Puts the card in a collection of its own space, or out of any
    public function setCardSet(?CardSet $cardSet): static
    {
        $this->cardSet = $cardSet?->getProject() === $this->project ? $cardSet : null;

        return $this;
    }

    // Another card merged into this one: its note under this one's, its steps after these, its feedback after this one's with their screenshots, it left without any so its removal deletes none; a done card opens again - refused past the checklist's ceiling
    public function absorb(self $other): static
    {
        if ($other === $this) {
            return $this;
        }
        self::expectRoom(\count($this->checklist) + \count($other->checklist));
        $note = implode("\n\n", array_filter([trim((string) $this->note), trim((string) $other->getNote())], static fn (string $text): bool => '' !== $text));
        $this->note = '' === $note ? null : $note;
        // The other card's lines numbered again after this one's, its numbers meaning nothing here
        $theirs = static fn (array $lines): array => array_map(static function (array $line): array {
            unset($line['n']);

            return $line;
        }, array_values($lines));
        $this->checklist = [...array_values($this->getSteps()), ...$theirs($other->getSteps()), ...array_values($this->getFeedback()), ...$theirs($other->getFeedback())];
        $other->setChecklist([]);

        return $this->settle()->reopen();
    }

    // A new card copied from this one in the same project and collection, following the same template: title marked as a copy, note, date, reference, source, what does it and its steps all unticked; neither its plan, its links, its runs nor its wait
    public function duplicate(string $suffix): self
    {
        $steps = array_map(static function (array $step): array {
            // A screenshot belongs to the card it was sent on, the copy never sharing its file, nor who ticked a step, why a machine left a feedback open or the problem a report follows
            unset($step['done'], $step['doneAt'], $step['doneBy'], $step['img'], $step['r'], $step['s'], $step['k'], $step['c']);

            return $step;
        }, $this->checklist);

        return new self($this->project, mb_substr($this->title . $suffix, 0, 500))
            ->setNote($this->note)
            ->setDue($this->due)
            ->setDoc($this->doc)
            ->setSourceUrl($this->sourceUrl)
            ->setCardSet($this->cardSet)
            ->follow($this->template)
            ->setChecklist($steps);
    }

    // Whether the card can start a new pass: at least one of its steps ticked, a card of a plan playing its part once
    public function isRelaunchable(): bool
    {
        return null === $this->plan && [] !== array_filter($this->getSteps(), static fn (array $step): bool => $step['done'] ?? false);
    }

    // The same card for a new pass: its steps unticked, its comments left as they are, the runs of the last pass off its steps, back to do on its next month
    public function relaunch(\DateTimeImmutable $now): static
    {
        $lines = array_map(static function (array $line): array {
            if (!($line['feedback'] ?? false)) {
                unset($line['done'], $line['doneAt'], $line['doneBy']);
            }

            return $line;
        }, $this->checklist);

        return $this->restep($lines, [], $now)->markDone(null)->toNextMonth($now);
    }

    // The card's day and those of its steps moved by the same number of months: one, or as many as bring it to the current month; a card without any day keeps none
    private function toNextMonth(\DateTimeImmutable $now): static
    {
        $days = array_column($this->getSteps(), 'due');
        $from = $this->due ?? ([] === $days ? null : new \DateTimeImmutable(min($days)));
        if (null === $from) {
            return $this;
        }
        $months = max(1, 12 * ((int) $now->format('Y') - (int) $from->format('Y')) + (int) $now->format('n') - (int) $from->format('n'));
        $this->due = null === $this->due ? null : self::monthsLater($this->due, $months);
        foreach ($this->checklist as $index => $line) {
            if (isset($line['due'])) {
                $this->checklist[$index]['due'] = self::monthsLater(new \DateTimeImmutable($line['due']), $months)->format('Y-m-d');
            }
        }

        return $this->settle();
    }

    // The same day some months later, or the last day of that month when it is shorter
    private static function monthsLater(\DateTimeImmutable $day, int $months): \DateTimeImmutable
    {
        $month = $day->modify('first day of +' . $months . ' months');

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min((int) $day->format('j'), (int) $month->format('t')));
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): static
    {
        $this->image = $image;

        return $this;
    }

    // A card of a collection of sheets: a picture, a title and a pitch, no steps nor state
    public function isSheet(): bool
    {
        return null !== $this->cardSet && $this->cardSet->isSheets();
    }

    public function getDoneAt(): ?\DateTimeImmutable
    {
        return $this->doneAt;
    }

    // Marks the card done on a day, or back to do when null, an abandoned one included
    public function markDone(?\DateTimeImmutable $day): static
    {
        $this->doneAt = $day;
        $this->status = null === $day ? CardStatus::Ready : CardStatus::Done;

        return $this;
    }

    // Marks the card abandoned on a day, closed without being deleted, put back to do by markDone(null)
    public function markAbandoned(\DateTimeImmutable $day): static
    {
        $this->doneAt = $day;
        $this->status = CardStatus::Abandoned;

        return $this;
    }

    public function getSourceId(): ?string
    {
        return $this->sourceId;
    }

    public function setSourceId(?string $sourceId): static
    {
        $this->sourceId = $sourceId;

        return $this;
    }

    /**
     * @return Collection<int, Run>
     */
    public function getRuns(): Collection
    {
        return $this->runs;
    }

    public function addRun(Run $run): static
    {
        $this->runs->add($run);

        return $this;
    }

    // Most recent execution, null before the first
    public function lastRun(): ?Run
    {
        $last = $this->runs->last();

        return false === $last ? null : $last;
    }

    // The last run when the feedback can be handed back to its action: ended, on a step still on the card
    public function getFeedbackRun(): ?Run
    {
        $last = $this->lastRun();

        return null !== $last && !$last->getStatus()->isActive() && isset($this->checklist[$last->getStep() ?? Run::LEFT_STEP]) ? $last : null;
    }

    // Runs waiting in the queue or held by a machine, oldest first
    /** @return list<Run> */
    public function activeRuns(): array
    {
        return array_values(array_filter($this->runs->toArray(), static fn (Run $run): bool => $run->getStatus()->isActive()));
    }

    // Latest run of a checklist step
    public function stepRun(int $index): ?Run
    {
        return $this->stepRuns()[$index] ?? null;
    }

    // Steps whose files are out of date, a step they need, directly or through others, having had its run write files after theirs, by index
    /** @return list<int> */
    public function staleSteps(): array
    {
        $written = [];
        foreach ($this->stepRuns() as $index => $run) {
            if (RunStatus::Done === $run->getStatus() && [] !== $run->getFiles() && null !== $run->getFinishedAt()) {
                $written[$index] = $run->getFinishedAt();
            }
        }
        $stale = [];
        foreach ($written as $index => $at) {
            if ([] !== array_filter($this->stepNeedsAll($index), static fn (int $need): bool => isset($written[$need]) && $written[$need] > $at)) {
                $stale[] = $index;
            }
        }
        sort($stale);

        return $stale;
    }

    // Indices of every step a step needs, those they need in turn included
    /** @return list<int> */
    private function stepNeedsAll(int $index): array
    {
        $found = [];
        $todo = $this->stepNeeds($index);
        while ([] !== $todo) {
            $need = array_pop($todo);
            if ($need !== $index && !isset($found[$need])) {
                $found[$need] = true;
                array_push($todo, ...$this->stepNeeds($need));
            }
        }

        return array_keys($found);
    }

    // Latest run of each checklist step in one pass over the runs
    /** @return array<int, Run> */
    public function stepRuns(): array
    {
        $runs = [];
        foreach ($this->runs as $run) {
            if (isset($this->checklist[$run->getStep() ?? Run::LEFT_STEP])) {
                $runs[(int) $run->getStep()] = $run;
            }
        }

        return $runs;
    }
}
