<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PilotBundle\Tests\Mcp;

use c975L\ConfigBundle\Contract\UserInterface;
use c975L\ConfigBundle\Entity\AgentToken;
use c975L\ConfigBundle\Mcp\McpServer;
use c975L\ConfigBundle\Service\ConfigServiceInterface;
use c975L\PilotBundle\Entity\Action;
use c975L\PilotBundle\Entity\Card;
use c975L\PilotBundle\Entity\CardSet;
use c975L\PilotBundle\Entity\Credit;
use c975L\PilotBundle\Entity\Doc;
use c975L\PilotBundle\Entity\Machine;
use c975L\PilotBundle\Entity\PlanTemplate;
use c975L\PilotBundle\Entity\Project;
use c975L\PilotBundle\Entity\Run;
use c975L\PilotBundle\Enum\FeedbackOrigin;
use c975L\PilotBundle\Enum\RunStatus;
use c975L\PilotBundle\Mcp\PilotCreditTools;
use c975L\PilotBundle\Mcp\PilotDocTools;
use c975L\PilotBundle\Mcp\PilotMcpProvider;
use c975L\PilotBundle\Mcp\PilotSettingsTools;
use c975L\PilotBundle\Mcp\PilotTools;
use c975L\PilotBundle\Repository\ActionRepository;
use c975L\PilotBundle\Repository\CardRepository;
use c975L\PilotBundle\Repository\CardSetRepository;
use c975L\PilotBundle\Repository\CreditRepository;
use c975L\PilotBundle\Repository\DocRepository;
use c975L\PilotBundle\Repository\MachineRepository;
use c975L\PilotBundle\Repository\PlanTemplateRepository;
use c975L\PilotBundle\Repository\ProjectRepository;
use c975L\PilotBundle\Repository\RunRepository;
use c975L\PilotBundle\Security\PilotAccess;
use c975L\PilotBundle\Security\PilotScope;
use c975L\PilotBundle\Service\CardFiller;
use c975L\PilotBundle\Service\CardFlow;
use c975L\PilotBundle\Service\CardImages;
use c975L\PilotBundle\Service\CardMarkdown;
use c975L\PilotBundle\Service\CardRemoval;
use c975L\PilotBundle\Service\CreditOutlook;
use c975L\PilotBundle\Service\PilotUrls;
use c975L\PilotBundle\Service\PlanFactory;
use c975L\PilotBundle\Service\Planning;
use c975L\PilotBundle\Service\RunOrder;
use c975L\PilotBundle\Service\RunOutputs;
use c975L\PilotBundle\Service\StepOrder;
use c975L\PilotBundle\Tests\Fixtures\TestEntityManager;
use Doctrine\ORM\EntityManager;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[RequiresPhpExtension('pdo_sqlite')]
class PilotMcpProviderTest extends TestCase
{
    private EntityManager $entityManager;
    private Project $catalog;
    private Project $other;
    private Card $card;
    private Card $hidden;
    private bool $admin = false;
    private bool $writable = true;
    /** @var list<string> */
    private array $denied = [];

    protected function setUp(): void
    {
        $this->entityManager = TestEntityManager::create(true);
        $this->catalog = new Project('catalog', 'Catalog');
        $this->other = new Project('other', 'Other');
        $this->card = new Card($this->catalog, 'item-1')->setDue(new \DateTimeImmutable('2026-11-19'))->addStep('step-1')->addStep('step-2')->setStepAction(0, 'action-1');
        $this->hidden = new Card($this->other, 'item-2');
        foreach ([$this->catalog, $this->other, new CardSet($this->catalog, 'Stories'), new CardSet($this->catalog, 'Replies'), new Doc('catalog-file-1', 'file-1')->setProject($this->catalog)->write('summary-1', 'detail-1'), new Doc('other-file-2', 'file-2')->setProject($this->other), $this->card, $this->hidden, new Action('action-1')->declare('Action 1', [])->addProject($this->catalog), new Action('action-2')->declare('Action 2', ['item'])] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    // What a client sends around its requests answers without an error: the notification after the handshake accepted, the stream it may open refused
    public function testNotificationAndStream(): void
    {
        $this->assertSame(202, $this->send(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->getStatusCode());
        $this->assertSame(405, $this->send([], 'GET')->getStatusCode());
    }

    // The admin sees and reads every space, a reading token given only the reading tools
    public function testAdminAndReadingToken(): void
    {
        $this->admin = true;
        $this->assertSame(['catalog', 'other'], array_column($this->tool('pilot_spaces'), 'slug'));
        $this->assertStringStartsWith('# item-2', $this->tool('pilot_card', ['card' => $this->hidden->getId()])['markdown']);

        $this->writable = false;
        $this->assertSame(['pilot_spaces', 'pilot_cards', 'pilot_card', 'pilot_finished_runs', 'pilot_docs', 'pilot_doc', 'pilot_templates', 'pilot_template', 'pilot_actions', 'pilot_machines', 'pilot_credit_outlook'], array_column($this->call(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])['result']['tools'], 'name'));
    }

    // The handshake answers on the site's own host, the tools listed with the writing ones not marked read-only and the deleting ones marked destructive
    public function testInitializeAndListTools(): void
    {
        $initialized = $this->call(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'client-1', 'version' => '1.0']]]);
        $this->assertSame(McpServer::NAME, $initialized['result']['serverInfo']['name']);
        $this->assertStringContainsString('Cards are tasks grouped in spaces', $initialized['result']['instructions']);

        $tools = array_column($this->call(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])['result']['tools'], null, 'name');
        $this->assertSame(['pilot_spaces', 'pilot_cards', 'pilot_card', 'pilot_add_card', 'pilot_tick_step', 'pilot_comment', 'pilot_edit_card', 'pilot_add_steps', 'pilot_edit_step', 'pilot_move_line', 'pilot_delete_line', 'pilot_delete_group', 'pilot_close_card', 'pilot_relaunch_card', 'pilot_run_step', 'pilot_cancel_run', 'pilot_order_runs', 'pilot_finished_runs', 'pilot_merge_cards', 'pilot_delete_card', 'pilot_docs', 'pilot_doc', 'pilot_write_doc', 'pilot_templates', 'pilot_template', 'pilot_template_save', 'pilot_actions', 'pilot_action_offer', 'pilot_machines', 'pilot_machine_edit', 'pilot_collection_save', 'pilot_credit_outlook', 'pilot_credit_set'], array_keys($tools));
        $this->assertTrue($tools['pilot_card']['annotations']['readOnlyHint']);
        $this->assertFalse($tools['pilot_add_card']['annotations']['readOnlyHint']);
        $this->assertFalse($tools['pilot_edit_card']['annotations']['destructiveHint']);
        $this->assertTrue($tools['pilot_merge_cards']['annotations']['destructiveHint']);
        $this->assertSame(['space', 'title'], $tools['pilot_add_card']['inputSchema']['required']);
    }

    // The admin makes a template, offers it to a space and changes its steps, laid at once on the open card following it; a member, an undeclared action and a bad « after » refused, its parameters trimmed
    public function testTemplates(): void
    {
        $this->assertStringContainsString('Only an administrator', $this->toolError('pilot_template_save', ['name' => 'Template 1', 'steps' => [['title' => 'step-1']]]));

        $this->admin = true;
        $made = $this->tool('pilot_template_save', ['name' => 'Template 1', 'spaces' => ['catalog'], 'steps' => [['title' => 'step-1', 'action' => 'action-2', 'params' => ['item' => '1']], ['title' => 'step-2', 'after' => [], 'group' => 'Group 1']]]);
        $this->assertSame(['catalog'], $made['spaces']);
        $this->assertSame([['number' => 1, 'title' => 'step-1', 'action' => 'action-2', 'params' => ['item' => '1']], ['number' => 2, 'title' => 'step-2', 'after' => [], 'group' => 'Group 1']], $made['steps']);
        $this->assertStringContainsString('no machine declares', $this->toolError('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1', 'action' => 'action-9']]]));
        $this->assertStringContainsString('waits for a step it cannot', $this->toolError('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1', 'after' => [1]]]]));
        $this->assertStringContainsString('waits for a step it cannot', $this->toolError('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1'], ['title' => 'step-2', 'after' => '1']]]));
        $this->assertSame(['item' => '1'], $this->tool('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1', 'action' => 'action-2', 'params' => [' item ' => ' 1 ', 'bad name' => '2']]]])['steps'][0]['params']);

        $template = $this->entityManager->find(PlanTemplate::class, $made['id']);
        $card = new Card($this->catalog, 'item-3')->follow($template)->setChecklist([['t' => 'step-1', 'action' => 'action-2', 'params' => ['item' => '1'], 'done' => true]]);
        $this->entityManager->persist($card);
        $this->entityManager->flush();
        $saved = $this->tool('pilot_template_save', ['template' => (string) $made['id'], 'steps' => [['title' => 'step-1', 'action' => 'action-2', 'params' => ['item' => '1']], ['title' => 'step-3']]]);

        $this->assertSame(1, $saved['open']);
        $this->assertSame([['Template 1', 2, 1]], array_map(static fn (array $row): array => [$row['name'], $row['steps'], $row['open']], $this->tool('pilot_templates')));
        $this->assertSame(['step-1', 'step-3'], array_column($card->getChecklist(), 't'));
        $this->assertTrue($card->getChecklist()[0]['done'] ?? false);
    }

    // A template step costs an amount on a credit of the settings, laid on its open cards as an estimate; an unknown credit or an amount below 1 refused
    public function testTemplateCost(): void
    {
        $this->admin = true;
        $this->entityManager->persist(new Credit('item-1')->setLabel('Item 1'));
        $made = $this->tool('pilot_template_save', ['name' => 'Template 1', 'steps' => [['title' => 'step-1']]]);
        $card = new Card($this->catalog, 'item-3')->follow($this->entityManager->find(PlanTemplate::class, $made['id']))->setChecklist([['t' => 'step-1']]);
        $this->entityManager->persist($card);
        $this->entityManager->flush();

        $saved = $this->tool('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1', 'cost' => ['credit' => ' item-1 ', 'amount' => 400]]]]);

        $this->assertSame(['credit' => 'item-1', 'amount' => 400], $saved['steps'][0]['cost']);
        $this->assertSame(['credit' => 'item-1', 'amount' => 400, 'guess' => true], $card->getChecklist()[0]['cost']);
        $this->assertStringContainsString('Step 1 costs', $this->toolError('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1', 'cost' => ['credit' => 'item-9', 'amount' => 400]]]]));
        $this->assertStringContainsString('Step 1 costs', $this->toolError('pilot_template_save', ['template' => 'Template 1', 'steps' => [['title' => 'step-1', 'cost' => ['credit' => 'item-1', 'amount' => 0]]]]));
    }

    // The admin offers an action to the spaces given and sets a machine's spaces and runs at once, a machine unknown refused
    public function testActionsAndMachines(): void
    {
        $this->admin = true;
        $machine = new Machine('machine-1', str_repeat('a', 64))->seen(['action-2' => ['label' => 'Action 2', 'params' => ['item']]], new \DateTimeImmutable('2026-11-20 09:59:50'));
        $this->entityManager->persist($machine);
        $this->entityManager->flush();

        $this->assertSame(['key' => 'action-2', 'spaces' => ['catalog', 'other']], $this->tool('pilot_action_offer', ['action' => 'action-2', 'spaces' => ['catalog', 'other']]));
        $this->assertSame(['machine-1'], array_column($this->tool('pilot_actions'), 'machines', 'key')['action-2']);
        $this->assertSame([2, ['other'], true, ['action-2']], array_values(array_intersect_key($this->tool('pilot_machine_edit', ['machine' => 'machine-1', 'parallel' => 2, 'spaces' => ['other']]), array_flip(['parallel', 'spaces', 'online', 'actions']))));
        $this->assertStringContainsString('No machine', $this->toolError('pilot_machine_edit', ['machine' => 'machine-9']));
    }

    // Whoever manages a space adds a collection and gives it a template the space offers, one it does not offer refused as one that does not exist
    public function testCollections(): void
    {
        $offered = new PlanTemplate('Template 1', [['title' => 'step-1']])->addProject($this->catalog);
        $this->entityManager->persist($offered);
        $this->entityManager->persist(new PlanTemplate('Template 2', [['title' => 'step-1']]));
        $this->entityManager->flush();

        $this->assertSame(['space' => 'catalog', 'collection' => 'Sheets', 'item' => 'sheet', 'template' => 'Template 1', 'sheets' => true], $this->tool('pilot_collection_save', ['space' => 'catalog', 'name' => 'Sheets', 'item' => 'sheet', 'template' => 'Template 1', 'sheets' => true]));
        $this->assertSame('Template 1', $this->tool('pilot_collection_save', ['space' => 'catalog', 'collection' => 'Sheets', 'item' => 'card'])['template']);
        $this->assertStringContainsString('does not offer', $this->toolError('pilot_collection_save', ['space' => 'catalog', 'collection' => 'Stories', 'template' => 'Template 2']));
        $this->assertStringContainsString('does not offer the template "Template 9"', $this->toolError('pilot_collection_save', ['space' => 'catalog', 'collection' => 'Stories', 'template' => 'Template 9']));
        $this->assertStringContainsString('No space', $this->toolError('pilot_collection_save', ['space' => 'other', 'name' => 'Sheets']));
    }

    // The admin reads what each credit leaves before its renewal and the later steps that could spend it; a member is refused
    public function testCreditOutlook(): void
    {
        $this->entityManager->persist(new Credit('item-1')->setLabel('Item 1')->setRemaining(10)->setRenewsOn(new \DateTimeImmutable('2026-11-08')));
        $later = new Card($this->catalog, 'item-3')->setDue(new \DateTimeImmutable('2027-01-02'))->setChecklist([['t' => 'step-1', 'cost' => ['credit' => 'item-1', 'amount' => 4]]]);
        $this->entityManager->persist($later);
        $this->entityManager->flush();
        $this->assertStringContainsString('Only an administrator', $this->call(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'pilot_credit_outlook', 'arguments' => new \stdClass()]])['result']['content'][0]['text']);

        $this->admin = true;
        $outlook = $this->tool('pilot_credit_outlook');

        $this->assertSame(['item-1', '2026-12-08', 10, 'fine'], [$outlook[0]['credit'], $outlook[0]['renews'], $outlook[0]['left'], $outlook[0]['tone']]);
        $this->assertSame([$later->getId(), 'step-1', 4, []], [$outlook[0]['steps'][0]['card'], $outlook[0]['steps'][0]['text'], $outlook[0]['steps'][0]['amount'], $outlook[0]['steps'][0]['awaits']]);
    }

    // The admin types in a balance by hand with its renewal; a credit read from its service, a bad day or a member refused
    public function testCreditSet(): void
    {
        $typed = new Credit('item-1')->setLabel('Item 1');
        $this->entityManager->persist($typed);
        $this->entityManager->persist(new Credit('item-2')->setLabel('Item 2')->setProvider('d-id'));
        $this->entityManager->flush();
        $this->assertStringContainsString('Only an administrator', $this->toolError('pilot_credit_set', ['credit' => 'item-1', 'remaining' => 5]));

        $this->admin = true;

        $this->assertSame(['credit' => 'item-1', 'remaining' => 70, 'renews' => '2026-12-08'], $this->tool('pilot_credit_set', ['credit' => 'item-1', 'remaining' => 70, 'renews' => '2026-12-08']));
        $this->assertSame(70, $typed->getRemaining());
        $this->assertStringContainsString('read from its service', $this->toolError('pilot_credit_set', ['credit' => 'item-2', 'remaining' => 5]));
        $this->assertStringContainsString('no day', $this->toolError('pilot_credit_set', ['credit' => 'item-1', 'remaining' => 5, 'renews' => '08/12/2026']));
    }

    // Only the spaces the account sees are listed, with their open cards counted and their collections
    public function testSpacesKeptToTheAccount(): void
    {
        $this->assertSame([['slug' => 'catalog', 'name' => 'Catalog', 'open' => 1, 'collections' => ['Replies', 'Stories']]], $this->tool('pilot_spaces'));
    }

    // Without a space nor words, the open cards due today or late; a card of another space never shows
    public function testCardsDueAndSearched(): void
    {
        $this->assertSame(['item-1'], array_column($this->tool('pilot_cards'), 'title'));
        $this->assertSame('0/2', $this->tool('pilot_cards', ['space' => 'catalog'])[0]['steps']);
        $this->assertSame([], $this->tool('pilot_cards', ['search' => 'item-2']));
    }

    // A card reads as markdown with its steps indexed, a step ticked by its index and a comment added
    public function testReadTickAndComment(): void
    {
        $read = $this->tool('pilot_card', ['card' => $this->card->getId()]);
        $this->assertStringStartsWith('# item-1', $read['markdown']);
        $this->assertSame('https://site.example/pilot/catalog#card-' . $this->card->getId(), $read['url']);
        $this->assertSame([0, 1], array_column($read['steps'], 'index'));

        $this->assertSame([['done' => true], ['done' => true]], [$this->tool('pilot_tick_step', ['card' => $this->card->getId(), 'step' => 1]), $this->tool('pilot_tick_step', ['card' => $this->card->getId(), 'step' => 1])]);
        $this->assertSame(['done' => false], $this->tool('pilot_tick_step', ['card' => $this->card->getId(), 'step' => 0, 'done' => false]));
        $this->assertSame(['index' => 2], $this->tool('pilot_comment', ['card' => $this->card->getId(), 'text' => 'comment-1']));
        $this->assertSame(['done' => true], $this->tool('pilot_tick_step', ['card' => $this->card->getId(), 'step' => 2]));
        $this->entityManager->clear();
        $card = $this->entityManager->find(Card::class, $this->card->getId());
        $this->assertTrue($card->getChecklist()[1]['done']);
        $this->assertSame('comment-1', $card->getFeedback()[2]['t']);
        $this->assertTrue($card->getFeedback()[2]['done']);
    }

    // The card reaches the agent as written, its note and comments as they are
    public function testReadGivesTheCardAsWritten(): void
    {
        $this->card->setNote('note-1')->addFeedback('feedback-1');
        $this->entityManager->flush();

        $read = $this->tool('pilot_card', ['card' => $this->card->getId()]);
        $this->assertStringContainsString("note-1\n", $read['markdown']);
        $this->assertSame(['feedback-1'], array_column($read['comments'], 'text'));
        $this->assertSame(['step-1', 'step-2'], array_column($read['steps'], 'text'));
    }

    // A card added to a served space with its note and day, a malformed day or an unserved space refused as a tool error
    public function testAddCard(): void
    {
        $added = $this->tool('pilot_add_card', ['space' => 'catalog', 'title' => 'item-3', 'note' => 'note-1', 'due' => '2026-12-01']);
        $card = $this->entityManager->find(Card::class, $added['id']);
        $this->assertSame('note-1', $card->getNote());
        $this->assertSame('2026-12-01', $card->getDue()?->format('Y-m-d'));

        $this->assertSame('The day "01/12/2026" is not YYYY-MM-DD.', $this->toolError('pilot_add_card', ['space' => 'catalog', 'title' => 'item-4', 'due' => '01/12/2026']));
        $this->assertSame('No space "other".', $this->toolError('pilot_add_card', ['space' => 'other', 'title' => 'item-4']));
    }

    // A card added in a collection named, laid with the steps of its template, an unknown collection refused with those of the space
    public function testAddCardInCollection(): void
    {
        $template = new PlanTemplate('Template 1', [['title' => 'step-1'], ['title' => 'step-2']]);
        $this->entityManager->persist($template);
        $this->entityManager->createQuery('SELECT s FROM ' . CardSet::class . " s WHERE s.name = 'Stories'")->getSingleResult()->setTemplate($template);
        $this->entityManager->flush();

        $added = $this->tool('pilot_add_card', ['space' => 'catalog', 'title' => 'item-3', 'collection' => 'stories']);
        $this->entityManager->clear();
        $card = $this->entityManager->find(Card::class, $added['id']);
        $this->assertSame('Stories', $card->getCardSet()?->getName());
        $this->assertSame('Template 1', $card->getTemplate()?->getName());
        $this->assertSame(['step-1', 'step-2'], array_column($this->tool('pilot_card', ['card' => $added['id']])['steps'], 'text'));
        $this->assertSame('No collection "films" in this space, only: Replies, Stories.', $this->toolError('pilot_add_card', ['space' => 'catalog', 'title' => 'item-4', 'collection' => 'films']));
    }

    // Only the fields given change, an empty day sending the card to the backlog, a collection chosen by its name, an unknown one refused with those of the space
    public function testEditCard(): void
    {
        $id = $this->card->getId();
        $this->tool('pilot_edit_card', ['card' => $id, 'title' => 'item-9', 'due' => '', 'collection' => 'stories']);
        $this->assertSame('No collection "films" in this space, only: Replies, Stories.', $this->toolError('pilot_edit_card', ['card' => $id, 'collection' => 'films']));
        $this->assertSame('No space "other".', $this->toolError('pilot_edit_card', ['card' => $id, 'space' => 'other']));
        $this->entityManager->clear();
        $card = $this->entityManager->find(Card::class, $id);
        $this->assertSame('item-9', $card->getTitle());
        $this->assertNull($card->getDue());
        $this->assertSame('Stories', $card->getCardSet()?->getName());
    }

    // The links of a card written, read back then cleared, an address that is none or too long refused with the card left as it was
    public function testEditCardLinks(): void
    {
        $id = $this->card->getId();
        $this->tool('pilot_edit_card', ['card' => $id, 'sourceUrl' => ' https://example.com/item-1 ', 'resultUrl' => 'https://example.com/result']);
        foreach (['javascript:alert(1)', 'https://example.com/' . str_repeat('a', 500)] as $refused) {
            $this->assertStringContainsString('is not an http(s) address', $this->toolError('pilot_edit_card', ['card' => $id, 'sourceUrl' => $refused]));
        }
        $this->entityManager->clear();
        $read = $this->tool('pilot_card', ['card' => $id]);
        $this->assertSame(['https://example.com/item-1', 'https://example.com/result'], [$read['sourceUrl'], $read['resultUrl']]);

        $this->tool('pilot_edit_card', ['card' => $id, 'sourceUrl' => '']);
        $read = $this->tool('pilot_card', ['card' => $id]);
        $this->assertSame([null, 'https://example.com/result'], [$read['sourceUrl'], $read['resultUrl']]);
    }

    // Steps added after the others, the card closed then opened again, abandoned then opened again
    public function testAddStepsAndClose(): void
    {
        $id = $this->card->getId();
        $this->assertSame(['step-1', 'step-2', 'step-3'], array_column($this->tool('pilot_add_steps', ['card' => $id, 'steps' => ['step-3', ' ']])['steps'], 'text'));
        $this->assertSame('Book', $this->tool('pilot_add_steps', ['card' => $id, 'steps' => ['step-4'], 'group' => 'Book'])['steps'][3]['group'] ?? null);
        $this->assertSame(['status' => 'done'], $this->tool('pilot_close_card', ['card' => $id]));
        $this->assertSame(['status' => 'ready'], $this->tool('pilot_close_card', ['card' => $id, 'done' => false]));
        $this->tool('pilot_edit_card', ['card' => $id, 'due' => '2026-11-01']);
        $this->tool('pilot_tick_step', ['card' => $id, 'step' => 0]);
        $this->assertSame(['status' => 'ready', 'due' => '2026-12-01'], $this->tool('pilot_relaunch_card', ['card' => $id]));
        $this->assertSame(['status' => 'abandoned'], $this->tool('pilot_close_card', ['card' => $id, 'abandoned' => true]));
        $this->assertSame(['status' => 'ready'], $this->tool('pilot_close_card', ['card' => $id, 'done' => false]));
    }

    // A card merged into another carries its note, steps and comments there and is deleted; a card into itself refused
    public function testMergeAndDelete(): void
    {
        $twin = new Card($this->catalog, 'item-1 bis')->setNote('note-2')->addStep('step-9')->addFeedback('comment-9');
        $this->entityManager->persist($twin);
        $this->entityManager->flush();
        $twinId = (int) $twin->getId();
        $id = (int) $this->card->getId();

        $this->assertSame('A card is not merged into itself.', $this->toolError('pilot_merge_cards', ['card' => $id, 'into' => $id]));
        $this->assertSame(['step-1', 'step-2', 'step-9'], array_column($this->tool('pilot_merge_cards', ['card' => $twinId, 'into' => $id])['steps'], 'text'));
        $this->entityManager->clear();
        $this->assertNull($this->entityManager->find(Card::class, $twinId));
        $card = $this->entityManager->find(Card::class, $id);
        $this->assertSame('note-2', $card->getNote());
        $this->assertSame(['comment-9'], array_column(array_values($card->getFeedback()), 't'));

        $this->assertSame(['deleted' => $id], $this->tool('pilot_delete_card', ['card' => $id]));
        $this->entityManager->clear();
        $this->assertNull($this->entityManager->find(Card::class, $id));
        $this->assertSame('No card ' . $this->hidden->getId() . '.', $this->toolError('pilot_delete_card', ['card' => $this->hidden->getId()]));
    }

    // A card with steps is never merged into a card following a checklist template, which takes its steps from the template
    public function testMergeRefusedIntoATemplateCard(): void
    {
        $template = new PlanTemplate('catalog', [['title' => 'step-1']]);
        $this->entityManager->persist($template);
        $this->card->follow($template);
        $twin = new Card($this->catalog, 'item-1 bis')->addStep('step-9');
        $this->entityManager->persist($twin);
        $this->entityManager->flush();

        $this->assertSame('The card follows a checklist template: add the steps to its template.', $this->toolError('pilot_merge_cards', ['card' => (int) $twin->getId(), 'into' => (int) $this->card->getId()]));
    }

    // Two cards whose checklists would pass the ceiling together are not merged, the card merged away kept
    public function testMergeRefusedPastTheCeiling(): void
    {
        $twin = new Card($this->catalog, 'item-1 bis')->setChecklist(array_fill(0, Card::MAX_CHECKLIST, ['t' => 'step-9']));
        $this->entityManager->persist($twin);
        $this->entityManager->flush();
        $twinId = (int) $twin->getId();

        $this->assertSame('flow.checklist_full', $this->toolError('pilot_merge_cards', ['card' => $twinId, 'into' => (int) $this->card->getId()]));
        $this->entityManager->clear();
        $this->assertNotNull($this->entityManager->find(Card::class, $twinId));
    }

    // A step naming an action queued for a machine, its run then read on the step; a step naming none or already queued refused
    public function testRunStep(): void
    {
        $id = $this->card->getId();
        $this->assertSame('queued', $this->tool('pilot_run_step', ['card' => $id, 'step' => 0])['status']);
        $this->assertSame('The card has no step 1 naming a machine action.', $this->toolError('pilot_run_step', ['card' => $id, 'step' => 1]));
        $this->assertSame('flow.not_now', $this->toolError('pilot_run_step', ['card' => $id, 'step' => 0]));
        $steps = $this->tool('pilot_card', ['card' => $id])['steps'];
        $this->assertSame(['index' => 0, 'text' => 'step-1', 'done' => false, 'number' => 1, 'action' => 'action-1', 'run' => 'queued'], $steps[0]);
    }

    // A step naming an action its space is not offered never queued, whoever wrote it, the card left as it was
    public function testRunStepRefusesActionNotOffered(): void
    {
        $id = (int) $this->card->getId();
        $this->tool('pilot_edit_step', ['card' => $id, 'step' => 0, 'action' => 'action-2']);

        $this->assertSame('flow.not_offered', $this->toolError('pilot_run_step', ['card' => $id, 'step' => 0]));
        $this->assertArrayNotHasKey('run', $this->tool('pilot_card', ['card' => $id])['steps'][0]);
        $this->tool('pilot_edit_step', ['card' => $id, 'step' => 0, 'action' => 'action-1']);
        $this->assertSame('queued', $this->tool('pilot_run_step', ['card' => $id, 'step' => 0])['status']);
    }

    // A step given its action and that action's parameters, only what is given changing; an unknown action or step refused
    public function testEditStep(): void
    {
        $id = (int) $this->card->getId();

        $this->assertSame(['index' => 1, 'text' => 'step-2', 'action' => 'action-2', 'params' => ['item' => 'item-1'], 'group' => null, 'due' => null], $this->tool('pilot_edit_step', ['card' => $id, 'step' => 1, 'action' => 'action-2', 'params' => ['item' => 'item-1', 'bad name' => 'item-2']]));
        $this->assertSame(['index' => 1, 'text' => 'step-3', 'action' => 'action-2', 'params' => ['item' => 'item-1'], 'group' => null, 'due' => null], $this->tool('pilot_edit_step', ['card' => $id, 'step' => 1, 'text' => 'step-3']));
        $this->assertSame(['index' => 1, 'text' => 'step-3', 'action' => null, 'params' => [], 'group' => null, 'due' => null], $this->tool('pilot_edit_step', ['card' => $id, 'step' => 1, 'action' => '']));
        $this->assertSame('No machine declares the action action-9.', $this->toolError('pilot_edit_step', ['card' => $id, 'step' => 1, 'action' => 'action-9']));
        $this->assertSame('The card has no step 5.', $this->toolError('pilot_edit_step', ['card' => $id, 'step' => 5]));
    }

    // A step named by its number rather than its index, given a group and a day, kept apart for the dashboard; a comment made a step; a number no line holds refused
    public function testEditStepByNumberWithGroupDayAndComment(): void
    {
        $id = (int) $this->card->getId();
        $edited = $this->tool('pilot_edit_step', ['card' => $id, 'line' => 2, 'group' => 'Book', 'due' => '2026-12-24']);
        $this->assertSame(['Book', '2026-12-24'], [$edited['group'], $edited['due']]);
        $this->assertSame('2026-12-24', $this->entityManager->find(Card::class, $id)?->getStepDue()?->format('Y-m-d'));
        $this->assertSame(['done' => true], $this->tool('pilot_tick_step', ['card' => $id, 'line' => 2]));
        $this->assertSame('The card has no line numbered 99.', $this->toolError('pilot_tick_step', ['card' => $id, 'line' => 99]));

        $comment = $this->tool('pilot_comment', ['card' => $id, 'text' => 'comment-1'])['index'];
        $made = $this->tool('pilot_edit_step', ['card' => $id, 'step' => $comment, 'toStep' => true]);
        $this->assertSame('comment-1', $made['text']);
        $card = $this->tool('pilot_card', ['card' => $id]);
        $this->assertSame(['step-1', 'step-2', 'comment-1'], array_column($card['steps'], 'text'));
        $this->assertSame([], $card['comments']);
    }

    // A step laid by the card's checklist template is changed on the template alone: its action, parameters and text refused
    public function testEditStepKeepsTheTemplateAction(): void
    {
        $template = new PlanTemplate('catalog', [['title' => 'step-1', 'action' => 'action-1']]);
        $this->entityManager->persist($template);
        $this->card->follow($template);
        $this->entityManager->flush();
        $id = (int) $this->card->getId();

        foreach ([['action' => 'action-2'], ['params' => ['item' => 'item-1']], ['text' => 'step-2']] as $change) {
            $this->assertSame('This step comes from the checklist template the card follows: it is changed on the template.', $this->toolError('pilot_edit_step', ['card' => $id, 'step' => 0, ...$change]));
        }
        $step = $this->tool('pilot_card', ['card' => $id])['steps'][0];
        $this->assertSame(['step-1', 'action-1'], [$step['text'], $step['action']]);
    }

    // A comment and a step deleted, by number and by index, the others kept; a line no card holds and a template step refused
    public function testDeleteLine(): void
    {
        $id = (int) $this->card->getId();
        $this->tool('pilot_comment', ['card' => $id, 'text' => 'comment-1']);
        $this->tool('pilot_comment', ['card' => $id, 'text' => 'comment-2']);
        $number = (int) array_column($this->tool('pilot_card', ['card' => $id])['comments'], 'number', 'text')['comment-2'];

        $this->assertSame(['deleted' => 'comment-2'], $this->tool('pilot_delete_line', ['card' => $id, 'line' => $number]));
        $this->assertSame(['deleted' => 'step-1'], $this->tool('pilot_delete_line', ['card' => $id, 'step' => 0]));
        $card = $this->tool('pilot_card', ['card' => $id]);
        $this->assertSame(['step-2'], array_column($card['steps'], 'text'));
        $this->assertSame(['comment-1'], array_column($card['comments'], 'text'));
        $this->assertSame('The card has no step or comment 9.', $this->toolError('pilot_delete_line', ['card' => $id, 'step' => 9]));

        $template = new PlanTemplate('catalog', [['title' => 'step-2']]);
        $this->entityManager->persist($template);
        $this->card->follow($template);
        $this->entityManager->flush();
        $this->assertSame('This step comes from the checklist template the card follows: it is removed on the template.', $this->toolError('pilot_delete_line', ['card' => $id, 'step' => 0]));
    }

    // A visitor's comment tells its origin and keeps its words from every tool until a member accepted them
    public function testUnacceptedReportWithheld(): void
    {
        $this->card->addReport(FeedbackOrigin::Visitor, '1:1', 'words-1');
        $this->entityManager->flush();
        $id = (int) $this->card->getId();
        $card = $this->tool('pilot_card', ['card' => $id]);
        $index = $card['comments'][0]['index'];

        $this->assertSame('visitor', $card['comments'][0]['origin']);
        $answers = [$card, $this->tool('pilot_move_line', ['card' => $id, 'step' => $index]), $this->toolError('pilot_edit_step', ['card' => $id, 'step' => $index, 'toStep' => true]), $this->tool('pilot_delete_line', ['card' => $id, 'step' => $index])];
        $this->assertStringNotContainsString('words-1', (string) json_encode($answers));
    }

    // Moves comment or step before one of its kind, step taking the group, refusing other kinds and templated steps
    public function testMoveLine(): void
    {
        $id = (int) $this->card->getId();
        $this->tool('pilot_add_steps', ['card' => $id, 'steps' => ['step-3'], 'group' => 'group-1']);
        foreach (['comment-1', 'comment-2', 'comment-3'] as $text) {
            $this->tool('pilot_comment', ['card' => $id, 'text' => $text]);
        }
        $card = $this->tool('pilot_card', ['card' => $id]);
        $numbers = array_column([...$card['steps'], ...$card['comments']], 'number', 'text');

        $this->assertSame(['comment-3', 'comment-1', 'comment-2'], $this->tool('pilot_move_line', ['card' => $id, 'line' => $numbers['comment-3'], 'before' => $numbers['comment-1']])['comments']);
        $this->assertSame(['comment-1', 'comment-2', 'comment-3'], $this->tool('pilot_move_line', ['card' => $id, 'line' => $numbers['comment-3']])['comments']);
        $this->assertSame(['step-2', 'step-1', 'step-3'], $this->tool('pilot_move_line', ['card' => $id, 'line' => $numbers['step-1'], 'before' => $numbers['step-3']])['steps']);
        $this->assertSame('group-1', $this->card->getChecklist()[1]['g']);
        $this->assertSame('A step only goes before a step, a comment before a comment.', $this->toolError('pilot_move_line', ['card' => $id, 'line' => $numbers['step-1'], 'before' => $numbers['comment-1']]));
        $this->assertSame('The card has no step or comment 9.', $this->toolError('pilot_move_line', ['card' => $id, 'step' => 9]));

        $template = new PlanTemplate('catalog', [['title' => 'step-2']]);
        $this->entityManager->persist($template);
        $this->card->follow($template);
        $this->entityManager->flush();
        $this->toolError('pilot_move_line', ['card' => $id, 'line' => $numbers['step-1']]);
        $this->assertSame(['comment-2', 'comment-3', 'comment-1'], $this->tool('pilot_move_line', ['card' => $id, 'line' => $numbers['comment-1']])['comments']);
    }

    // A group taken apart keeps its steps out of any group, one deleted with its steps leaves the others; a group the card lacks and a card following a template refused
    public function testDeleteGroup(): void
    {
        $id = (int) $this->card->getId();
        $this->tool('pilot_add_steps', ['card' => $id, 'steps' => ['step-3', 'step-4'], 'group' => 'group-1']);
        $this->tool('pilot_add_steps', ['card' => $id, 'steps' => ['step-5'], 'group' => 'group-2']);

        $this->assertSame(['group' => 'group-1', 'steps' => ['step-3', 'step-4'], 'deleted' => false], $this->tool('pilot_delete_group', ['card' => $id, 'group' => 'group-1']));
        $this->assertSame(['group' => 'group-2', 'steps' => ['step-5'], 'deleted' => true], $this->tool('pilot_delete_group', ['card' => $id, 'group' => 'group-2', 'steps' => true]));
        $steps = $this->tool('pilot_card', ['card' => $id])['steps'];
        $this->assertSame(['step-1', 'step-2', 'step-3', 'step-4'], array_column($steps, 'text'));
        $this->assertSame([], array_filter(array_column($steps, 'group')));
        $this->assertSame('The card has no group "group-1".', $this->toolError('pilot_delete_group', ['card' => $id, 'group' => 'group-1']));

        $this->tool('pilot_add_steps', ['card' => $id, 'steps' => ['step-6'], 'group' => 'group-3']);
        $this->card->follow(new PlanTemplate('catalog', [['title' => 'step-1']]));
        $this->entityManager->persist($this->card->getTemplate());
        $this->entityManager->flush();
        $this->assertSame('flow.template_steps', $this->toolError('pilot_delete_group', ['card' => $id, 'group' => 'group-3']));
    }

    // A run queued then withdrawn, the card back to do; nothing left to withdraw refused, as is an account that may not run
    public function testCancelRun(): void
    {
        $id = (int) $this->card->getId();
        $run = $this->tool('pilot_run_step', ['card' => $id, 'step' => 0])['run'];

        $this->assertSame(['url' => 'https://site.example/pilot/catalog#card-' . $id, 'run' => $run, 'status' => 'cancelled', 'cardStatus' => 'ready'], $this->tool('pilot_cancel_run', ['card' => $id, 'run' => $run]));
        $this->assertSame('flow.not_now', $this->toolError('pilot_cancel_run', ['card' => $id]));
        $this->assertSame('cancelled', $this->tool('pilot_card', ['card' => $id])['steps'][0]['run']);

        $this->denied = [PilotAccess::RUN];
        $this->assertSame('This account may not do that on card ' . $id . '.', $this->toolError('pilot_cancel_run', ['card' => $id]));
    }

    // The steps a machine finished lately read with their card and state, of a space or of all, one withdrawn left out
    public function testFinishedRuns(): void
    {
        $run = $this->tool('pilot_run_step', ['card' => $this->card->getId(), 'step' => 0])['run'];
        $this->assertSame([], $this->tool('pilot_finished_runs'));

        $this->entityManager->find(Run::class, $run)->finish(RunStatus::Failed, 'error', [], new \DateTimeImmutable('2026-11-19 10:00'));
        $this->entityManager->flush();
        $finished = $this->tool('pilot_finished_runs', ['space' => 'catalog']);
        $this->assertSame([$run], array_column($finished, 'run'));
        $this->assertSame(['failed', 'error', 'catalog'], [$finished[0]['status'], $finished[0]['message'], $finished[0]['space']]);
    }

    // The queue read, then put in a new order, the first given taken first
    public function testOrderRuns(): void
    {
        $other = new Card($this->catalog, 'item-3')->addStep('step-1')->setStepAction(0, 'action-1');
        $this->entityManager->persist($other);
        $this->entityManager->flush();
        $first = $this->tool('pilot_run_step', ['card' => $this->card->getId(), 'step' => 0])['run'];
        $second = $this->tool('pilot_run_step', ['card' => $other->getId(), 'step' => 0])['run'];

        $this->assertSame([$first, $second], array_column($this->tool('pilot_order_runs'), 'run'));
        $queue = $this->tool('pilot_order_runs', ['runs' => [$second]]);
        $this->assertSame([$first, $second], array_column($queue, 'run'));
        $queue = $this->tool('pilot_order_runs', ['runs' => [$second, $first]]);
        $this->assertSame([$second, $first], array_column($queue, 'run'));
        $this->assertSame(['item-3', 'step-1'], [$queue[0]['title'], $queue[0]['step']]);
    }

    // Files listed and read within the spaces served, one added, one rewritten floor by floor and attached to a card
    public function testDocs(): void
    {
        $this->assertSame(['catalog-file-1'], array_column($this->tool('pilot_docs'), 'slug'));
        $this->assertSame([], $this->tool('pilot_docs', ['search' => 'file-2']));
        $this->assertStringContainsString('detail-1', $this->tool('pilot_doc', ['doc' => 'catalog-file-1'])['markdown']);
        $this->assertSame('No file "other-file-2".', $this->toolError('pilot_doc', ['doc' => 'other-file-2']));
        $number = $this->tool('pilot_docs')[0]['number'];
        $this->assertSame($number, $this->tool('pilot_doc', ['doc' => (string) $number])['number']);
        $this->assertStringContainsString('detail-1', $this->tool('pilot_doc', ['doc' => '#' . $number])['markdown']);

        $added = $this->tool('pilot_write_doc', ['space' => 'catalog', 'title' => 'file-3', 'summary' => 'summary-3']);
        $this->assertSame('catalog-file-3', $added['slug']);
        $this->assertSame('A new file needs a title.', $this->toolError('pilot_write_doc', ['space' => 'catalog']));
        $this->tool('pilot_write_doc', ['doc' => 'catalog-file-1', 'detail' => 'detail-9']);
        $this->tool('pilot_edit_card', ['card' => $this->card->getId(), 'doc' => (string) $added['number']]);
        $this->assertSame($added['number'], $this->tool('pilot_write_doc', ['doc' => (string) $added['number'], 'detail' => 'detail-3'])['number']);
        $this->tool('pilot_edit_card', ['card' => $this->card->getId(), 'doc' => 'catalog-file-1']);
        $this->assertSame('No file "other-file-2" in this space.', $this->toolError('pilot_edit_card', ['card' => $this->card->getId(), 'doc' => 'other-file-2']));
        $this->entityManager->clear();
        $doc = $this->entityManager->find(Doc::class, $this->entityManager->find(Card::class, $this->card->getId())->getDoc()?->getId());
        $this->assertSame(['summary-1', 'detail-9'], [$doc->getSummary(), $doc->getDetail()]);
        $this->assertSame('catalog-file-1', $this->entityManager->find(Card::class, $this->card->getId())->getDoc()?->getSlug());
    }

    // A number names a card or a reference: pilot_card reads both and says which, the tools of the one name those of the other, nothing told of what the account does not see
    public function testOneNumberForCardsAndReferences(): void
    {
        $number = $this->tool('pilot_docs')[0]['number'];
        $card = (int) $this->card->getId();
        $this->assertNotSame($number, $card);
        $read = $this->tool('pilot_card', ['card' => $number]);
        $this->assertSame(['reference', $number], [$read['kind'], $read['number']]);
        $this->assertStringContainsString('detail-1', $read['markdown']);
        $this->assertSame('card', $this->tool('pilot_card', ['card' => $card])['kind']);
        $this->assertSame([$number], array_column($this->tool('pilot_docs', ['search' => '#' . $number]), 'number'));
        $this->assertSame($number . ' is a reference, not a card: write it with pilot_write_doc.', $this->toolError('pilot_comment', ['card' => $number, 'text' => 'comment-1']));
        $this->assertSame($card . ' is a card, not a file: read it with pilot_card.', $this->toolError('pilot_doc', ['doc' => (string) $card]));
        $this->assertSame('No file "' . $this->hidden->getId() . '".', $this->toolError('pilot_doc', ['doc' => (string) $this->hidden->getId()]));

        $this->denied = [PilotAccess::EDIT];
        $this->assertSame('No card ' . $number . '.', $this->toolError('pilot_card', ['card' => $number]));
    }

    // A file archived out of its space's references and brought back by the agent, its text and date left as they were
    public function testDocArchived(): void
    {
        $updated = $this->tool('pilot_docs')[0]['updated'];
        $this->tool('pilot_write_doc', ['doc' => 'catalog-file-1', 'archived' => true]);
        $this->assertSame([true, $updated], [$this->tool('pilot_docs')[0]['archived'], $this->tool('pilot_docs')[0]['updated']]);
        $this->assertStringContainsString('detail-1', $this->tool('pilot_doc', ['doc' => 'catalog-file-1'])['markdown']);

        $this->tool('pilot_write_doc', ['doc' => 'catalog-file-1', 'archived' => false]);
        $this->assertFalse($this->tool('pilot_docs')[0]['archived']);
    }

    // A file shown in the tabs of several collections by their names, its text and date left as they were, an unknown one refused, an empty list taking it out of them all, and one of no space having none
    public function testDocCollections(): void
    {
        $doc = $this->entityManager->createQuery('SELECT d FROM ' . Doc::class . " d WHERE d.slug = 'catalog-file-1'")->getSingleResult();
        $updated = $doc->getUpdatedAt();
        $this->assertSame([], $this->tool('pilot_docs')[0]['collections']);
        $this->assertEqualsCanonicalizing(['Stories', 'Replies'], $this->tool('pilot_write_doc', ['doc' => 'catalog-file-1', 'collections' => ['stories', 'Replies']])['collections']);
        $this->assertSame($updated, $doc->getUpdatedAt());
        $this->entityManager->clear();
        $this->assertEqualsCanonicalizing(['Stories', 'Replies'], $this->tool('pilot_docs')[0]['collections']);
        $this->assertStringStartsWith('No collection "Pages" in this space, only: ', $this->toolError('pilot_write_doc', ['doc' => 'catalog-file-1', 'collections' => ['Pages']]));

        $this->tool('pilot_write_doc', ['doc' => 'catalog-file-1', 'detail' => 'detail-9']);
        $this->assertCount(2, $this->tool('pilot_doc', ['doc' => 'catalog-file-1'])['collections']);
        $this->tool('pilot_write_doc', ['doc' => 'catalog-file-1', 'collections' => []]);
        $this->assertSame([], $this->tool('pilot_doc', ['doc' => 'catalog-file-1'])['collections']);
        $this->assertSame(['Stories'], $this->tool('pilot_write_doc', ['space' => 'catalog', 'title' => 'file-4', 'collections' => ['Stories']])['collections']);

        $this->admin = true;
        $this->entityManager->persist(new Doc('free-file', 'free-file'));
        $this->entityManager->flush();
        $this->assertSame('A file of no space has no collection.', $this->toolError('pilot_write_doc', ['doc' => 'free-file', 'collections' => ['Stories']]));
    }

    // A guest of a space, seeing it without editing there, opens none of its files, as on their page
    public function testDocsRefusedToAGuest(): void
    {
        $this->denied = [PilotAccess::EDIT];
        $this->assertSame('No file "catalog-file-1".', $this->toolError('pilot_doc', ['doc' => 'catalog-file-1']));
        $this->denied = [];
        $number = (string) $this->tool('pilot_docs')[0]['number'];
        $this->denied = [PilotAccess::EDIT];
        $this->assertSame('No file "' . $number . '".', $this->toolError('pilot_doc', ['doc' => $number]));
        $this->assertSame('This account may not do that in the space "catalog".', $this->toolError('pilot_docs', ['space' => 'catalog']));
        $this->assertSame('No file "catalog-file-1".', $this->toolError('pilot_write_doc', ['doc' => 'catalog-file-1', 'detail' => 'detail-9']));
    }

    // A card of a space the account does not see is refused like an unknown one, for reading as for writing, a gesture its role does not hold said so
    public function testUnseenCardRefused(): void
    {
        $message = 'No card ' . $this->hidden->getId() . '.';
        $this->assertSame($message, $this->toolError('pilot_card', ['card' => $this->hidden->getId()]));
        $this->assertSame($message, $this->toolError('pilot_comment', ['card' => $this->hidden->getId(), 'text' => 'comment-1']));
        $this->assertSame('The card has no step or comment 5.', $this->toolError('pilot_tick_step', ['card' => $this->card->getId(), 'step' => 5]));

        $this->denied = [PilotAccess::DELETE];
        $this->assertSame('This account may not do that on card ' . $this->card->getId() . '.', $this->toolError('pilot_delete_card', ['card' => $this->card->getId()]));
    }

    // The decoded result of a tool, its text being the JSON the tool returned
    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    private function tool(string $name, array $arguments = []): array
    {
        $result = $this->call(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]])['result'];
        $this->assertFalse($result['isError'] ?? false, $result['content'][0]['text'] ?? '');

        return json_decode($result['content'][0]['text'], true, flags: \JSON_THROW_ON_ERROR);
    }

    // The message of a tool refusing its call
    /** @param array<string, mixed> $arguments */
    private function toolError(string $name, array $arguments): string
    {
        $result = $this->call(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])['result'];
        $this->assertTrue($result['isError']);

        return $result['content'][0]['text'];
    }

    // The decoded JSON-RPC answer to a message sent with the agent token
    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function call(array $message): array
    {
        $response = $this->send($message);
        $this->assertSame(200, $response->getStatusCode());
        $body = $response instanceof StreamedResponse ? $this->streamed($response) : (string) $response->getContent();

        return json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
    }

    // The body a streamed answer writes, its last data event when it is one
    private function streamed(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $body = (string) ob_get_clean();
        preg_match_all('/^data: (.+)$/m', $body, $events);

        return [] === $events[1] ? $body : (string) end($events[1]);
    }

    // A message sent to the site's MCP server on a host other than localhost, for an agent token of an account whose rights the test sets
    /** @param array<string, mixed> $message */
    private function send(array $message, string $method = 'POST'): Response
    {
        $server = ['HTTP_HOST' => 'site.example', 'HTTPS' => 'on', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_MCP_PROTOCOL_VERSION' => '2025-06-18'];
        $agentToken = new AgentToken()->setUser($this->createStub(UserInterface::class))->setName('agent-1')->setWritable($this->writable);

        return new McpServer([$this->provider()])->handle(Request::create('https://site.example/api/mcp', $method, server: $server, content: 'GET' === $method ? null : json_encode($message, \JSON_THROW_ON_ERROR)), $agentToken);
    }

    // The account's rights: the admin everything, otherwise a member of the catalog, short of the levels denied, seeing nothing of the other space
    private function access(): PilotAccess
    {
        $access = $this->createStub(PilotAccess::class);
        $access->method('isAdmin')->willReturnCallback(fn (): bool => $this->admin);
        $access->method('scope')->willReturnCallback(fn (): PilotScope => new PilotScope($this->admin, [(int) $this->catalog->getId()]));
        $access->method('can')->willReturnCallback(fn (Project | Card | Doc $subject, string $level): bool => $this->admin || (($subject instanceof Project ? $subject : $subject->getProject())?->getId() === $this->catalog->getId() && !\in_array($level, $this->denied, true)));

        return $access;
    }

    // The provider on the real repositories, the card addresses made on the test's host
    private function provider(): PilotMcpProvider
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($this->entityManager);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => 'https://site.example/pilot/' . ($parameters['slug'] ?? $parameters['space'] . '/' . $parameters['id']));
        $flow = new CardFlow(new MockClock('2026-11-20 10:00'), null, new ActionRepository($registry));
        $cards = new CardRepository($registry);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $root = sys_get_temp_dir() . '/pilot-mcp';
        $removal = new CardRemoval($this->entityManager, new CardImages($root), new RunOutputs($root));
        $access = $this->access();
        $tools = new PilotTools(new ProjectRepository($registry), $cards, new CardFiller(new PlanFactory($flow)), $flow, new CardMarkdown($urls), new PilotUrls($urls), $this->entityManager, new MockClock('2026-11-20 10:00'), new CardSetRepository($registry), $removal, $translator, new DocRepository($registry), $access, new ActionRepository($registry), new RunOrder(new RunRepository($registry), $access), new RunRepository($registry), new StepOrder($cards, new MockClock('2026-11-20 10:00')));
        $docs = new PilotDocTools(new ProjectRepository($registry), new DocRepository($registry), $cards, $this->entityManager, $urls, $access, new CardSetRepository($registry));
        $credits = new PilotCreditTools(new Planning($cards, $this->createStub(ConfigServiceInterface::class), new MockClock('2026-11-20 10:00')), new CreditRepository($registry), new CreditOutlook(), $access, new PilotUrls($urls), $this->entityManager, new MockClock('2026-11-20 10:00'));

        $settings = new PilotSettingsTools(new ProjectRepository($registry), new PlanTemplateRepository($registry), new ActionRepository($registry), new MachineRepository($registry), new CardSetRepository($registry), $cards, new StepOrder($cards, new MockClock('2026-11-20 10:00')), new CardImages(sys_get_temp_dir()), $access, $this->entityManager, new MockClock('2026-11-20 10:00'), new CreditRepository($registry));

        return new PilotMcpProvider($tools, $docs, $credits, $settings);
    }
}
