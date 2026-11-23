<?php

namespace Tests\Feature;

require_once __DIR__ . '/UiTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Platform\ManagementBook\Models\ManagementBookAgendaItem;
use Platform\ManagementBook\Models\ManagementBookCommittee;
use Platform\ManagementBook\Models\ManagementBookDecision;
use Platform\ManagementBook\Models\ManagementBookDocument;
use Platform\ManagementBook\Models\ManagementBookMeeting;
use Tests\TestCase;

/**
 * „Verschieben in Sitzung“: Agenda-Punkte und Beschlüsse per Tool (move_to_meeting_id) und Sitzungsseite.
 * Aufruf: tests/run-in-taiste.sh tests/Feature/MeetingMoveTest.php
 */
class MeetingMoveTest extends TestCase
{
    use UiTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootModule();
        $this->withoutExceptionHandling();
    }

    private function runner(array $s): \Closure
    {
        $ctx = new ToolContext($s['user'], $s['team']);

        return fn (string $cls, array $args) => (new ('\\Platform\\ManagementBook\\Tools\\' . $cls)())->execute($args, $ctx);
    }

    private function strategyMeeting(array $s): ManagementBookMeeting
    {
        $strategy = ManagementBookCommittee::where('management_book_id', $s['book']->id)->where('type', 'strategy_meeting')->firstOrFail();

        return ManagementBookMeeting::create(['team_id' => $s['teamId'], 'committee_id' => $strategy->id, 'title' => 'Strategiemeeting 17.11.', 'scheduled_at' => now()->addWeeks(2)]);
    }

    /** LA-Punkt „Kapazität Dezember“ aus der Oktober-Sitzung (mit Beschluss und Unterlage). */
    private function capacityItem(array $s): ManagementBookAgendaItem
    {
        return $s['past']->agendaItems()->where('title', 'Kapazität Dezember')->firstOrFail();
    }

    public function test_move_agenda_item_with_decisions_and_documents(): void
    {
        $s = $this->seedBook();
        $run = $this->runner($s);
        $item = $this->capacityItem($s);

        $r = $run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $s['next']->id, 'duration_minutes' => 30]);
        $this->assertTrue($r->success, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString("nach Sitzung #{$s['next']->id} verschoben", $r->data['message']);
        $this->assertStringContainsString('1 Beschluss', $r->data['message']);
        $this->assertSame($s['next']->id, $r->data['agenda_item']['meeting_id']);
        $this->assertSame(2, $r->data['agenda_item']['position'], 'ans Ende der Ziel-Agenda');
        $this->assertSame(30, $r->data['agenda_item']['duration_minutes']);
        $this->assertSame($s['past']->id, $r->data['moved_from_meeting_id']);

        $dec = ManagementBookDecision::where('agenda_item_id', $item->id)->firstOrFail();
        $this->assertSame($s['next']->id, (int) $dec->meeting_id);
        $this->assertSame($s['next']->id, (int) ManagementBookDocument::where('agenda_item_id', $item->id)->value('meeting_id'));
        $this->assertSame(1, $s['past']->agendaItems()->count());

        // Position explizit
        $r = $run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $s['past']->id, 'position' => 0]);
        $this->assertTrue($r->success, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, $r->data['agenda_item']['position']);
    }

    public function test_kind_invalid_in_target_format_is_rejected(): void
    {
        $s = $this->seedBook();
        $run = $this->runner($s);
        $sMeeting = $this->strategyMeeting($s);
        $item = $this->capacityItem($s);

        // Art „regulation“ (Standard im LA) gibt es im Strategiemeeting nicht
        $r = $run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $sMeeting->id]);
        $this->assertFalse($r->success);
        $json = json_encode($r, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('VALIDATION_ERROR', $json);
        $this->assertStringContainsString('assessment, direction, info', $json);
        $this->assertSame($s['past']->id, (int) $item->fresh()->meeting_id);

        // Falsche Art zum Umzug: gegen das Zielformat geprüft
        $this->assertFalse($run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $sMeeting->id, 'kind' => 'regulation'])->success);

        // Mitwandernder Beschluss mit LA-Art (escalation) → ganzer Umzug schlägt fehl
        $esc = $s['past']->decisions()->create(['text' => 'Eskalation an GF', 'kind' => 'escalation', 'agenda_item_id' => $item->id]);
        $r = $run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $sMeeting->id, 'kind' => 'direction']);
        $this->assertFalse($r->success);
        $this->assertStringContainsString("#{$esc->id} (escalation)", json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame($s['past']->id, (int) $item->fresh()->meeting_id);
        $this->assertNull($item->fresh()->kind);
        $this->assertSame(0, ManagementBookDecision::where('meeting_id', $sMeeting->id)->count());
    }

    public function test_kind_passed_with_move_is_accepted(): void
    {
        $s = $this->seedBook();
        $run = $this->runner($s);
        $sMeeting = $this->strategyMeeting($s);
        $item = $this->capacityItem($s);

        $r = $run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $sMeeting->id, 'kind' => 'direction', 'outcome_checks' => ['priorities_set']]);
        $this->assertTrue($r->success, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('direction', $r->data['agenda_item']['kind']);
        $this->assertSame('Richtungsfrage', $r->data['agenda_item']['kind_label']);
        $this->assertSame(['priorities_set'], $r->data['agenda_item']['outcome_checks']);
        $this->assertSame(1, $r->data['agenda_item']['position']);

        // Beschluss ohne Art (LA-Standard measure) ist im Strategiemeeting erlaubt und wird festgeschrieben
        $dec = ManagementBookDecision::where('agenda_item_id', $item->id)->firstOrFail();
        $this->assertSame($sMeeting->id, (int) $dec->meeting_id);
        $this->assertSame('measure', $dec->kind);
        $this->assertSame('Maßnahme', $run('ListDecisionsTool', ['id' => $dec->id])->data['decision']['kind_label']);
    }

    public function test_decision_alone_loses_foreign_agenda_item(): void
    {
        $s = $this->seedBook();
        $run = $this->runner($s);
        $item = $this->capacityItem($s);
        $dec = ManagementBookDecision::where('agenda_item_id', $item->id)->firstOrFail();

        $r = $run('UpdateDecisionTool', ['id' => $dec->id, 'move_to_meeting_id' => $s['next']->id]);
        $this->assertTrue($r->success, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString("nach Sitzung #{$s['next']->id} verschoben", $r->data['message']);
        $this->assertSame($s['next']->id, $r->data['decision']['meeting_id']);
        $this->assertNull($r->data['decision']['agenda_item_id']);
        $this->assertSame($s['past']->id, (int) $item->fresh()->meeting_id, 'Agenda-Punkt bleibt');

        // agenda_item_id muss zur Zielsitzung gehören
        $r = $run('UpdateDecisionTool', ['id' => $dec->id, 'move_to_meeting_id' => $s['past']->id, 'agenda_item_id' => $s['next']->agendaItems()->value('id')]);
        $this->assertFalse($r->success);
        $this->assertStringContainsString('gehört nicht zur Zielsitzung', json_encode($r, JSON_UNESCAPED_UNICODE));
        $r = $run('UpdateDecisionTool', ['id' => $dec->id, 'move_to_meeting_id' => $s['past']->id, 'agenda_item_id' => $item->id]);
        $this->assertTrue($r->success, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame($item->id, $r->data['decision']['agenda_item_id']);

        // Art im Zielformat: escalation gibt es im Strategiemeeting nicht – mit kind geht es
        $sMeeting = $this->strategyMeeting($s);
        $dec->update(['kind' => 'escalation']);
        $this->assertFalse($run('UpdateDecisionTool', ['id' => $dec->id, 'move_to_meeting_id' => $sMeeting->id])->success);
        $r = $run('UpdateDecisionTool', ['id' => $dec->id, 'move_to_meeting_id' => $sMeeting->id, 'kind' => 'measure']);
        $this->assertTrue($r->success, json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertSame('measure', $r->data['decision']['kind']);
    }

    public function test_no_access_to_target_is_denied(): void
    {
        $s = $this->seedBook();
        $run = $this->runner($s);
        $item = $this->capacityItem($s);

        // Fremdes Book im selben Team (anderer Ersteller)
        $other = \Platform\Core\Models\User::create(['name' => 'O', 'email' => 'o@x.test', 'password' => 'x']);
        \Illuminate\Support\Facades\DB::table('team_user')->insert(['team_id' => $s['teamId'], 'user_id' => $other->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $foreignBook = app(\Platform\ManagementBook\Services\ManagementBookService::class)->create($other, $s['team'], ['title' => 'Fremdes Book']);
        $foreignCommittee = ManagementBookCommittee::create(['team_id' => $s['teamId'], 'management_book_id' => $foreignBook->id, 'name' => 'Fremd-LA', 'type' => 'steering_committee']);
        $foreign = ManagementBookMeeting::create(['team_id' => $s['teamId'], 'committee_id' => $foreignCommittee->id, 'title' => 'Fremde Sitzung', 'scheduled_at' => now()->addDays(3)]);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($s['user'])->allows('update', $foreign), 'Voraussetzung: kein Schreibrecht');

        $r = $run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => $foreign->id]);
        $this->assertFalse($r->success);
        $this->assertMatchesRegularExpression('/NOT_FOUND|ACCESS_DENIED/', json_encode($r));
        $r = $run('UpdateDecisionTool', ['id' => ManagementBookDecision::where('agenda_item_id', $item->id)->value('id'), 'move_to_meeting_id' => $foreign->id]);
        $this->assertFalse($r->success);
        $this->assertSame($s['past']->id, (int) $item->fresh()->meeting_id);

        // Unbekannte Sitzung
        $this->assertFalse($run('UpdateAgendaItemTool', ['id' => $item->id, 'move_to_meeting_id' => 999999])->success);
    }

    public function test_meeting_page_moves_item_and_decision(): void
    {
        $s = $this->seedBook();
        $sMeeting = $this->strategyMeeting($s);
        $item = $this->capacityItem($s);

        $this->get(route('management-book.meetings.show', $s['past']))->assertOk()->assertSee('In andere Sitzung verschieben');

        $c = app(\Platform\ManagementBook\Livewire\Meeting\Show::class);
        $c->setId('t' . uniqid());
        $c->setName('test');
        $c->mount($s['past']);

        $c->openMove('agenda_item', $item->id);
        $this->assertTrue($c->showMove);
        $labels = array_column($c->moveTargets, 'label', 'value');
        $this->assertArrayHasKey($sMeeting->id, $labels);
        $this->assertArrayHasKey($s['next']->id, $labels);
        $this->assertArrayNotHasKey($s['past']->id, $labels, 'eigene Sitzung ist kein Ziel');
        $this->assertStringContainsString('Strategiemeeting GF · ', $labels[$sMeeting->id]);
        $this->assertSame($sMeeting->id, array_key_first($labels), 'kommende zuerst');

        // Zielsitzung gewählt: regulation passt nicht → Standard des Zielformats vorgeschlagen
        $c->moveForm['meeting_id'] = (string) $sMeeting->id;
        $c->updatedMoveForm($sMeeting->id, 'meeting_id');
        $this->assertSame('assessment', $c->moveForm['kind']);
        $c->saveMove();
        $this->assertFalse($c->showMove);
        $this->assertSame($sMeeting->id, (int) $item->fresh()->meeting_id);
        $this->assertSame('assessment', $item->fresh()->kind);

        // Beschluss allein (ohne Agenda-Punkt) in den nächsten LA
        $dec = $s['past']->decisions()->where('text', 'Leihpersonal prüfen')->firstOrFail();
        $c->openMove('decision', $dec->id);
        $this->assertSame('measure', $c->moveForm['kind']);
        $c->moveForm['meeting_id'] = (string) $s['next']->id;
        $c->updatedMoveForm($s['next']->id, 'meeting_id');
        $c->saveMove();
        $this->assertSame($s['next']->id, (int) $dec->fresh()->meeting_id);
    }
}
