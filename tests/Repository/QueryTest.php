<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Repository;

use c975L\PilotBundle\Entity\Action;
use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Credit;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Machine;
use c975L\PilotBundle\Entity\Plan;
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\CardStatus;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Repository\ActionRepository;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Repository\CreditRepository;
use c975L\PilotBundle\Repository\DocRepository;
use c975L\PilotBundle\Repository\RunRepository;
use c975L\PilotBundle\Security\PilotScope;
use c975L\PilotBundle\Tests\Fixtures\TestEntityManager;
use c975L\PilotBundle\Tests\Fixtures\UserFixture;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\PersistentCollection;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

// The queries carrying a subquery, run on an in-memory database
#[RequiresPhpExtension('pdo_sqlite')]
class QueryTest extends TestCase
{
    private EntityManager $entityManager;
    private ManagerRegistry $registry;
    private Project $project;

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create(true);
        $this->registry = $this->createStub(ManagerRegistry::class);
        $this->registry->method('getManagerForClass')->willReturn($this->entityManager);
        $this->project = new Project('catalog', 'Catalog');
        $this->entityManager->persist($this->project);
    }

    // What runs spent comes off a balance typed in by hand in the database, never below zero, a blank balance, a service's one and an unknown key left alone, two debits in a row both counting
    public function testCreditSpend(): void
    {
        $typed = new Credit('item-1')->setRemaining(100);
        $short = new Credit('item-2')->setRemaining(10);
        $blank = new Credit('item-3');
        $read = new Credit('item-4')->setProvider('catalog')->setRemaining(99);
        foreach ([$typed, $short, $blank, $read] as $credit) {
            $this->entityManager->persist($credit->setLabel($credit->getKey()));
        }
        $this->entityManager->flush();
        $repository = new CreditRepository($this->registry);

        $repository->spend(['item-1' => 30, 'item-2' => 25, 'item-3' => 5, 'item-4' => 40, 'item-5' => 1], new \DateTimeImmutable('2026-11-21 10:00'));
        $repository->spend(['item-1' => 20], new \DateTimeImmutable('2026-11-21 10:00'));
        $this->entityManager->clear();

        $this->assertSame([50, 0, null, 99], array_map(fn (string $key): ?int => $repository->findOneBy(['key' => $key])?->getRemaining(), ['item-1', 'item-2', 'item-3', 'item-4']));
    }

    // A balance a run read is set on a balance typed in by hand, a blank one included, a service's one and an unknown key left alone
    public function testCreditBalance(): void
    {
        $typed = new Credit('item-1')->setRemaining(100);
        $blank = new Credit('item-2');
        $read = new Credit('item-3')->setProvider('catalog')->setRemaining(99);
        foreach ([$typed, $blank, $read] as $credit) {
            $this->entityManager->persist($credit->setLabel($credit->getKey()));
        }
        $this->entityManager->flush();
        $repository = new CreditRepository($this->registry);

        $repository->balance(['item-1' => 880, 'item-2' => 0, 'item-3' => 5, 'item-4' => 1], new \DateTimeImmutable('2026-11-21 10:00'));
        $this->entityManager->clear();

        $this->assertSame([880, 0, 99], array_map(fn (string $key): ?int => $repository->findOneBy(['key' => $key])?->getRemaining(), ['item-1', 'item-2', 'item-3']));
    }

    // One run of a card at a time: the next one waits while one is held or queued before it, other cards' runs being offered
    public function testQueuedIdsOneRunOfACardAtATime(): void
    {
        $card = $this->card('item-1');
        $first = new Run($card, 'build', [], 0);
        $second = new Run($card, 'build', [], 1);
        $other = new Run($this->card('item-2'), 'build', [], 0);
        $this->entityManager->flush();
        $repository = new RunRepository($this->registry);

        $this->assertSame([$first->getId(), $other->getId()], $repository->queuedIds(['build']));

        $machine = new Machine('machine-1', str_repeat('a', 64));
        $this->entityManager->persist($machine);
        $first->claim($machine, new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->assertSame([$other->getId()], $repository->queuedIds(['build']));

        $first->finish(RunStatus::Done, null, [], new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->assertSame([$second->getId(), $other->getId()], $repository->queuedIds(['build']));
    }

    // The queue goes by rank, the highest first, the runs never moved after them by arrival; the runs held come first on the list under way
    public function testQueueGoesByRank(): void
    {
        $first = new Run($this->card('item-1'), 'build', [], 0);
        $second = new Run($this->card('item-2'), 'build', [], 0);
        $third = new Run($this->card('item-3'), 'build', [], 0)->setPriority(2);
        $held = new Run($this->card('item-4'), 'build', [], 0);
        $this->entityManager->flush();
        $repository = new RunRepository($this->registry);

        $this->assertSame([$third->getId(), $first->getId(), $second->getId(), $held->getId()], $repository->queuedIds(['build']));

        $machine = new Machine('machine-1', str_repeat('c', 64));
        $this->entityManager->persist($machine);
        $held->claim($machine, new \DateTimeImmutable());
        $second->setPriority(1);
        $this->entityManager->flush();
        $this->assertSame([$held, $third, $second, $first], $repository->findActive(new PilotScope(true)));
    }

    // The runs finished over the last days are listed the latest first, of one space or all, a run withdrawn, one still under way and an older one left out
    public function testFindFinishedKeepsTheLastDays(): void
    {
        $now = new \DateTimeImmutable('2026-11-30 10:00');
        $other = new Project('other', 'Other');
        $this->entityManager->persist($other);
        $done = new Run($this->card('item-1'), 'build', [], 0);
        $failed = new Run($this->card('item-2'), 'build', [], 0);
        $outside = new Card($other, 'item-3');
        $this->entityManager->persist($outside);
        $elsewhere = new Run($outside, 'build', [], 0);
        $old = new Run($this->card('item-4'), 'build', [], 0);
        $cancelled = new Run($this->card('item-5'), 'build', [], 0);
        $queued = new Run($this->card('item-6'), 'build', [], 0);
        $done->finish(RunStatus::Done, null, [], $now->modify('-2 days'));
        $failed->finish(RunStatus::Failed, 'error', [], $now->modify('-1 day'));
        $elsewhere->finish(RunStatus::Done, null, [], $now->modify('-3 days'));
        $old->finish(RunStatus::Done, null, [], $now->modify('-8 days'));
        $cancelled->cancel($now);
        $this->entityManager->flush();
        $repository = new RunRepository($this->registry);

        $this->assertSame([$failed, $done, $elsewhere], $repository->findFinished(new PilotScope(true), $now));
        $this->assertSame([$failed, $done], $repository->findFinished(new PilotScope(true), $now, $this->project));
        $this->assertNotContains($queued, $repository->findFinished(new PilotScope(true), $now));
    }

    // An action's usual time is the median of its last runs done, from the moment a machine took each, none before a run is done
    public function testTypicalSecondsIsTheMedianOfTheRunsDone(): void
    {
        $machine = new Machine('machine-1', str_repeat('b', 64));
        $this->entityManager->persist($machine);
        $repository = new RunRepository($this->registry);
        $this->assertNull($repository->typicalSeconds('build'));

        foreach ([60, 300, 120] as $index => $seconds) {
            $start = new \DateTimeImmutable('2026-11-20 10:00');
            new Run($this->card('item-' . $index), 'build', [], 0)->claim($machine, $start)->finish(RunStatus::Done, null, [], $start->modify('+' . $seconds . ' seconds'));
        }
        $this->entityManager->flush();

        $this->assertSame(120, $repository->typicalSeconds('build'));
    }

    // The dashboard's dated cards come with their plan, its template and their collection, no query per card as it reads them
    public function testTheDatedCardsComeWithTheirPlanAndCollection(): void
    {
        $template = new PlanTemplate('catalog', [['title' => 'a']]);
        $cardSet = new CardSet($this->project, 'item-set');
        $this->entityManager->persist($template);
        $this->entityManager->persist($cardSet);
        $planned = $this->card('item-1')->placeIn(new Plan($template, $this->project, 'item-1'), 0)->setDue(new \DateTimeImmutable('2026-11-20'))->setCardSet($cardSet);
        $this->entityManager->persist($planned->getPlan());
        $this->entityManager->flush();
        $this->entityManager->clear();

        $cards = new CardRepository($this->registry)->findDatedUntil(new \DateTimeImmutable('2026-11-30'), new PilotScope(true));

        $this->assertCount(1, $cards);
        $unitOfWork = $this->entityManager->getUnitOfWork();
        foreach ([$cards[0]->getPlan(), $cards[0]->getTemplate(), $cards[0]->getCardSet()] as $related) {
            $this->assertNotNull($related);
            $this->assertFalse($unitOfWork->isUninitializedObject($related));
        }
    }

    // The open card of each plan of the template counts as the template's
    public function testFindOpenOfTemplateKeepsThePlansCards(): void
    {
        $template = new PlanTemplate('catalog', [['title' => 'a'], ['title' => 'b']]);
        $this->entityManager->persist($template);
        $planned = $this->card('item-1')->placeIn(new Plan($template, $this->project, 'item-1'), 0);
        $this->entityManager->persist($planned->getPlan());
        $this->entityManager->flush();

        $this->assertSame([$planned], new CardRepository($this->registry)->findOpenOfTemplate($template));
    }

    // The cards laid from a checklist template outside any plan count as the template's, those of a plan of another template and the done ones do not
    public function testFindOpenOfTemplateTakesTheFollowingCards(): void
    {
        $template = new PlanTemplate('catalog', [['title' => 'a']]);
        $other = new PlanTemplate('other', [['title' => 'a']]);
        $this->entityManager->persist($template);
        $this->entityManager->persist($other);
        $following = $this->card('item-1')->follow($template);
        $plan = new Plan($other, $this->project, 'item-2');
        $this->card('item-2')->follow($template)->placeIn($plan, 1);
        $this->entityManager->persist($plan);
        $this->card('item-3')->follow($template)->markDone(new \DateTimeImmutable('2026-11-19'));
        $this->card('item-4');
        $this->entityManager->flush();

        $this->assertSame([$following], new CardRepository($this->registry)->findOpenOfTemplate($template));
    }

    // A guest of a space sees there only the cards given to it, a contributor all of them, nobody the other spaces'
    public function testScopeKeepsTheCardsSeen(): void
    {
        $user = new UserFixture();
        $other = new Project('other', 'Other');
        $this->entityManager->persist($user);
        $this->entityManager->persist($other);
        $given = $this->card('item-1')->addAssignee($user);
        $this->card('item-2');
        $this->entityManager->persist(new Card($other, 'item-3'));
        $this->entityManager->flush();
        $repository = new CardRepository($this->registry);
        $id = (int) $this->project->getId();

        $this->assertSame([$given], $repository->findOpen($this->project, new PilotScope(false, [], [$id], $user)));
        $this->assertCount(2, $repository->findOpen($this->project, new PilotScope(false, [$id], [], $user)));
        $this->assertSame([], $repository->search('item-3', new PilotScope(false, [$id], [], $user)));
        $this->assertSame([$id => 1], $repository->countOpenByProject(new PilotScope(false, [], [$id], $user)));
        $this->assertCount(3, $repository->search('item', new PilotScope(true)));
    }

    // A card is found by its number, typed alone or as its page copies it, before the ones whose title holds it, within the scope only
    public function testSearchFindsACardByItsNumber(): void
    {
        $user = new UserFixture();
        $this->entityManager->persist($user);
        $card = $this->card('catalog')->markDone(new \DateTimeImmutable('2026-12-14'));
        $this->entityManager->flush();
        $id = (int) $card->getId();
        $holding = $this->card('item ' . $id);
        $this->entityManager->flush();
        $repository = new CardRepository($this->registry);
        $all = new PilotScope(true);

        $this->assertSame([$card, $holding], $repository->search((string) $id, $all));
        foreach (['#%d', 'n° %d', 'Carte n° %d', 'Card no. %d', 'Tarjeta n.º %d', 'Card no. %d.12', '%d.12'] as $written) {
            $this->assertSame([$card], $repository->search(sprintf($written, $id), $all), $written);
        }
        $this->assertSame([], $repository->search('version ' . $id, $all));
        $this->assertSame([], $repository->search('#' . $id, new PilotScope(false, [], [(int) $this->project->getId()], $user)));
    }

    // The cards waiting: for an answer or for a person a step's run asked for, open and seen by the account only
    public function testFindWaitingTakesTheCardsAStepWaitsOn(): void
    {
        $user = new UserFixture();
        $this->entityManager->persist($user);
        $answer = $this->card('item-1')->setWaitingOn('Member');
        $asked = $this->card('item-2')->setStatus(CardStatus::Waiting);
        $this->card('item-3');
        $this->card('item-4')->setWaitingOn('Member')->setStatus(CardStatus::Done);
        $this->entityManager->flush();
        $repository = new CardRepository($this->registry);

        $this->assertSame([$answer, $asked], $repository->findWaiting(new PilotScope(true)));
        $this->assertSame([], $repository->findWaiting(new PilotScope(false, [], [(int) $this->project->getId()], $user)));
    }

    // Donovan reads the cards holding any stem, in their steps too, and only those the account sees
    public function testFindHoldingKeepsToTheScope(): void
    {
        $user = new UserFixture();
        $other = new Project('other', 'Other');
        $this->entityManager->persist($user);
        $this->entityManager->persist($other);
        $noted = $this->card('item-1')->setNote('The catalog layout');
        $stepped = $this->card('item-2')->addStep('Check the catalog');
        $this->card('item-3');
        $this->entityManager->persist(new Card($other, 'catalog elsewhere'));
        $this->entityManager->flush();
        $repository = new CardRepository($this->registry);
        $id = (int) $this->project->getId();

        $this->assertEqualsCanonicalizing([$noted, $stepped], $repository->findHolding(['catal'], new PilotScope(false, [$id], [], $user)));
        $this->assertCount(3, $repository->findHolding(['catal', 'layou'], new PilotScope(true)));
        $this->assertSame($noted, $repository->findHolding(['catal', 'layou'], new PilotScope(false, [$id], [], $user), 1)[0]);
        $this->assertSame([$stepped], $repository->findHolding(['check'], new PilotScope(true)));
        $this->assertSame([], $repository->findHolding(['catal'], new PilotScope(false, [], [$id], $user)));
        $this->assertSame([], $repository->findHolding([], new PilotScope(true)));
    }

    // The done cards of a tab: counted by collection, listed for one collection or for none, a guest seeing only those given to it; the abandoned ones apart
    public function testDoneByCollection(): void
    {
        $user = new UserFixture();
        $set = new CardSet($this->project, 'catalog-set');
        $this->entityManager->persist($user);
        $this->entityManager->persist($set);
        $now = new \DateTimeImmutable();
        $inSet = $this->card('item-1')->setCardSet($set)->markDone($now);
        $own = $this->card('item-2')->markDone($now)->addAssignee($user);
        $open = $this->card('item-3');
        $abandoned = $this->card('item-4')->markAbandoned($now);
        $this->entityManager->flush();
        $repository = new CardRepository($this->registry);
        $id = (int) $this->project->getId();
        $all = new PilotScope(true);

        $counts = $repository->countClosed($this->project, $all, CardStatus::Done);
        ksort($counts);
        $this->assertSame([0 => 1, (int) $set->getId() => 1], $counts);
        $this->assertSame([$inSet], $repository->findClosed($this->project, $all, $set, CardStatus::Done));
        $this->assertSame([$own], $repository->findClosed($this->project, $all, null, CardStatus::Done));
        $this->assertSame([0 => 1], $repository->countClosed($this->project, new PilotScope(false, [], [$id], $user), CardStatus::Done));
        $this->assertSame([], $repository->findClosed($this->project, new PilotScope(false, [], [$id], $user), $set, CardStatus::Done));

        // The abandoned ones apart from the done ones, both out of the open cards
        $this->assertSame([0 => 1], $repository->countClosed($this->project, $all, CardStatus::Abandoned));
        $this->assertSame([$abandoned], $repository->findClosed($this->project, $all, null, CardStatus::Abandoned));
        $this->assertSame([$open], $repository->findOpen($this->project, $all));
        $this->assertSame([$id => 1], $repository->countOpenByProject($all));
    }

    // A machine serving some spaces takes only their runs, one serving every space all of them
    public function testQueuedIdsOfTheSpacesServed(): void
    {
        $other = new Project('other', 'Other');
        $this->entityManager->persist($other);
        $own = new Run($this->card('item-1'), 'build', [], 0);
        $foreign = new Card($other, 'item-2');
        $this->entityManager->persist($foreign);
        $away = new Run($foreign, 'build', [], 0);
        $this->entityManager->flush();
        $repository = new RunRepository($this->registry);

        $this->assertSame([$own->getId()], $repository->queuedIds(['build'], [(int) $this->project->getId()]));
        $this->assertSame([$own->getId(), $away->getId()], $repository->queuedIds(['build']));
    }

    // A machine declaring an action first words it, another machine declaring the same key changing nothing of it
    public function testActionWordedByItsFirstMachine(): void
    {
        $first = new Machine('machine-1', str_repeat('c', 64));
        $second = new Machine('machine-2', str_repeat('d', 64));
        $this->entityManager->persist($first);
        $this->entityManager->persist($second);
        $repository = new ActionRepository($this->registry);

        $repository->declare($first, ['build' => ['label' => 'Build', 'params' => ['item'], 'help' => 'help-1']]);
        $this->entityManager->flush();
        $repository->declare($second, ['other' => ['label' => 'Other', 'params' => []], 'build' => ['label' => 'Relabelled', 'params' => [], 'card' => true, 'help' => 'help-2']]);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $build = $repository->findOneBy(['key' => 'build']);
        $this->assertInstanceOf(Action::class, $build);
        $this->assertSame(['Build', ['item'], 'help-1', false, 1, 'machine-1'], [$build->getLabel(), $build->getParams(), $build->getHelp(), $build->isCardOnly(), $build->getPosition(), $build->getMachine()?->getName()]);
        $this->assertSame('machine-2', $repository->findOneBy(['key' => 'other'])?->getMachine()?->getName());
    }

    // A card of the project, persisted
    // A card comes up on its own day or on its nearest open step's when sooner, in that order; a card with neither stays out
    public function testDatedByTheirStepsToo(): void
    {
        $own = $this->card('item-1')->setDue(new \DateTimeImmutable('2026-12-10'));
        $step = $this->card('item-2')->addStep('step-1')->setStepDue(0, new \DateTimeImmutable('2026-12-05'));
        $both = $this->card('item-3')->setDue(new \DateTimeImmutable('2027-01-20'))->addStep('step-1')->setStepDue(0, new \DateTimeImmutable('2026-12-08'));
        $this->card('item-4');
        $this->entityManager->flush();
        $repository = new CardRepository($this->registry);
        $scope = new PilotScope(true);

        $this->assertSame([$step, $both, $own], $repository->findDatedUntil(new \DateTimeImmutable('2026-12-31'), $scope));
        $this->assertSame([$own], $repository->findDatedAfter(new \DateTimeImmutable('2026-12-08'), $scope));
    }

    // A file of a single card stays with it, done or not, a file shared by two cards or by none being a reference of the space, archived or not
    public function testReferencesLeaveAFileOfASingleCard(): void
    {
        $own = new Doc('catalog-item-1', 'item-1')->setProject($this->project);
        $shared = new Doc('catalog-item-2', 'item-2')->setProject($this->project);
        $free = new Doc('catalog-item-3', 'item-3')->setProject($this->project)->setArchived(true);
        foreach ([$own, $shared, $free] as $doc) {
            $this->entityManager->persist($doc);
        }
        $this->card('item-1')->setDoc($own)->markDone(new \DateTimeImmutable('2026-11-30'));
        $this->card('item-2')->setDoc($shared);
        $this->card('item-3')->setDoc($shared);
        $this->entityManager->flush();

        $this->assertSame(['item-2', 'item-3'], array_map(static fn (Doc $doc): string => $doc->getTitle(), new DocRepository($this->registry)->findReferences($this->project)));
    }

    // A file of a single card put in collections is a reference of the space too, given once with them all, read back in the order of their tabs
    public function testReferencesKeepAFileInACollection(): void
    {
        $second = new CardSet($this->project, 'Replies')->setPosition(2);
        $first = new CardSet($this->project, 'Stories')->setPosition(1);
        $own = new Doc('catalog-item-1', 'item-1')->setProject($this->project)->setCardSets([$second, $first]);
        $free = new Doc('catalog-item-2', 'item-2')->setProject($this->project);
        foreach ([$second, $first, $own, $free] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->card('item-1')->setDoc($own);
        $this->entityManager->flush();
        $this->entityManager->clear();
        $repository = new DocRepository($this->registry);

        $references = $repository->findReferences($this->entityManager->find(Project::class, $this->project->getId()));
        $this->assertSame([['item-1', ['Stories', 'Replies']], ['item-2', []]], $this->withCardSets($references));

        $this->entityManager->clear();
        $docs = $repository->search('item', new PilotScope(true));
        $repository->loadCardSets($docs);
        foreach ($docs as $doc) {
            $cardSets = $doc->getCardSets();
            $this->assertTrue($cardSets instanceof PersistentCollection && $cardSets->isInitialized());
        }
        $this->assertSame([['item-1', ['Stories', 'Replies']], ['item-2', []]], $this->withCardSets($docs));
    }

    // A collection deleted takes its line off its files, which stay in the space, the database cascading as in production
    public function testACollectionDeletedLeavesItsFiles(): void
    {
        $this->entityManager->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $cardSet = new CardSet($this->project, 'Stories');
        $this->entityManager->persist($cardSet);
        $this->entityManager->persist(new Doc('catalog-item-1', 'item-1')->setProject($this->project)->setCardSets([$cardSet]));
        $this->entityManager->flush();

        $this->entityManager->remove($cardSet);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->assertSame([['item-1', []]], $this->withCardSets(new DocRepository($this->registry)->findReferences($this->entityManager->find(Project::class, $this->project->getId()))));
    }

    // Each file's title with the names of its collections
    /**
     * @param list<Doc> $docs
     *
     * @return list<array{string, list<string>}>
     */
    private function withCardSets(array $docs): array
    {
        return array_map(static fn (Doc $doc): array => [$doc->getTitle(), array_values($doc->getCardSets()->map(static fn (CardSet $cardSet): string => $cardSet->getName())->toArray())], $docs);
    }

    // A file is found by its number, by its slug, and by a slug of digits alone no number takes
    public function testFindByKeyTakesTheNumberThenTheSlug(): void
    {
        $file = new Doc('catalog-item-1', 'item-1')->setProject($this->project);
        $digits = new Doc('2026', 'item-2');
        $this->entityManager->persist($file);
        $this->entityManager->persist($digits);
        $this->entityManager->flush();
        $repository = new DocRepository($this->registry);

        $this->assertSame($file, $repository->findByKey(' #' . $file->getId()));
        $this->assertSame($file, $repository->findByKey('catalog-item-1'));
        $this->assertSame($digits, $repository->findByKey('2026'));
        $this->assertNull($repository->findByKey('catalog-item-9'));
        $this->assertSame($file, $repository->findNumbered('Reference no. ' . $file->getId()));
        $this->assertNull($repository->findNumbered('catalog-item-1'));
        $this->assertSame([$file], $repository->search('#' . $file->getId(), new PilotScope(true)));
        $this->assertSame([], $repository->search('#' . $file->getId(), new PilotScope(false, [], [], new UserFixture())));
    }

    private function card(string $title): Card
    {
        $card = new Card($this->project, $title);
        $this->entityManager->persist($card);

        return $card;
    }
}
