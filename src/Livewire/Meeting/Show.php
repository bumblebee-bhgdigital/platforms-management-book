<?php

namespace Platform\ManagementBook\Livewire\Meeting;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Platform\ManagementBook\Enums\DecisionStatus;
use Platform\ManagementBook\Enums\MeetingStatus;
use Platform\ManagementBook\Exceptions\ManagementBookException;
use Platform\ManagementBook\Formats\CommitteeFormat;
use Platform\ManagementBook\Models\ManagementBookAgendaItem;
use Platform\ManagementBook\Models\ManagementBookDecision;
use Platform\ManagementBook\Models\ManagementBookDocument;
use Platform\ManagementBook\Models\ManagementBookMeeting;
use Platform\ManagementBook\Models\ManagementBookMeetingAttendee;
use Platform\ManagementBook\Services\CommitteeNodeService;
use Platform\ManagementBook\Services\MeetingMoveService;
use Platform\ManagementBook\Models\ManagementBookMinutes;
use Platform\Organization\Models\OrganizationEntity;

/**
 * Sitzungsseite. Felder, Arten, Erfolgsmessung, Ablauf und Leitfaden kommen aus dem Format des Gremientyps
 * (src/Formats): Lenkungsausschuss mit den vier Fragen und Handlungsfähigkeit, Strategiemeeting mit
 * Standortbestimmung und Richtungsentscheidungen, Board mit Bericht und Freigaben.
 * Alles frei schreibbar, keine Automatik.
 */
class Show extends Component
{
    public ManagementBookMeeting $meeting;

    public bool $showMeetingEdit = false;
    public bool $showItem = false;
    public bool $showDecision = false;
    public bool $showAttendee = false;
    public bool $showMinutes = false;
    public bool $showDocument = false;
    public bool $showTime = false;
    public bool $showMove = false;

    public ?int $editingItemId = null;
    public ?int $editingDecisionId = null;
    public ?int $editingMinutesId = null;

    public array $meetingForm = [];
    public array $itemForm = [];
    public array $decisionForm = [];
    public array $attendeeForm = ['user_id' => null, 'role' => 'member'];
    public array $minutesForm = ['content' => ''];
    public array $documentForm = ['title' => '', 'type' => '', 'agenda_item_id' => null];
    public array $timeForm = ['minutes' => 60, 'work_date' => '', 'note' => ''];
    public array $moveForm = ['type' => null, 'id' => null, 'title' => '', 'meeting_id' => null, 'kind' => null];
    /** @var array<int, array{value:int,label:string}> */
    public array $moveTargets = [];

    public function mount(ManagementBookMeeting $meeting): void
    {
        Gate::authorize('view', $meeting);
        $this->meeting = $meeting;
    }

    protected function format(): CommitteeFormat
    {
        return CommitteeFormat::for($this->meeting->committee?->type);
    }

    protected function authorizeEdit(): void
    {
        Gate::authorize('update', $this->meeting);
    }

    /** Kind muss zu dieser Sitzung gehören. */
    protected function child(string $class, int $id)
    {
        $model = $class::where('meeting_id', $this->meeting->id)->findOrFail($id);
        Gate::authorize('update', $model);

        return $model;
    }

    // ── Sitzung ──────────────────────────────────────────────

    public function setStatus(string $status): void
    {
        $this->authorizeEdit();
        if (MeetingStatus::tryFrom($status)) {
            $this->meeting->update(['status' => $status]);
        }
    }

    public function openMeetingEdit(): void
    {
        $this->authorizeEdit();
        $m = $this->meeting;
        $this->meetingForm = [
            'title' => $m->title,
            'scheduled_at' => $m->scheduled_at?->format('Y-m-d\TH:i'),
            'duration_minutes' => $m->duration_minutes,
            'location' => $m->location,
        ];
        $this->resetValidation();
        $this->showMeetingEdit = true;
    }

    public function saveMeeting(): void
    {
        $this->authorizeEdit();
        $this->validate([
            'meetingForm.title' => 'required|string|max:255',
            'meetingForm.scheduled_at' => 'nullable|date',
            'meetingForm.duration_minutes' => 'nullable|integer|min:1|max:1440',
            'meetingForm.location' => 'nullable|string|max:255',
        ]);
        $this->meeting->update([
            'title' => trim($this->meetingForm['title']),
            'scheduled_at' => $this->meetingForm['scheduled_at'] ?: null,
            'duration_minutes' => $this->meetingForm['duration_minutes'] ?: null,
            'location' => $this->meetingForm['location'] ?: null,
        ]);
        $this->showMeetingEdit = false;
    }

    public function deleteMeeting()
    {
        Gate::authorize('delete', $this->meeting);
        $committeeId = $this->meeting->committee_id;
        $this->meeting->delete();

        return $this->redirect(route('management-book.committees.show', $committeeId), navigate: true);
    }

    // ── Agenda mit Leitfaden ─────────────────────────────────

    public function openItem(?int $itemId = null): void
    {
        $this->authorizeEdit();
        $this->editingItemId = $itemId;
        $item = $itemId ? $this->child(ManagementBookAgendaItem::class, $itemId) : null;
        $format = $this->format();
        $this->itemForm = [
            'title' => $item?->title ?? '',
            'kind' => $item?->kind ?: $format->defaultAgendaKind(),
            'description' => $item?->description ?? '',
            'owner_user_id' => $item?->owner_user_id,
            'duration_minutes' => $item?->duration_minutes,
            'organization_entity_id' => $item?->organization_entity_id,
        ];
        // Nur die Leitfaden-Felder des Formats; andere Spalten bleiben beim Speichern unberührt.
        foreach (array_keys($format->agendaFields()) as $field) {
            $this->itemForm[$field] = $item?->{$field} ?? '';
        }
        $this->resetValidation();
        $this->showItem = true;
    }

    public function saveItem(): void
    {
        $this->authorizeEdit();
        $format = $this->format();
        $rules = [
            'itemForm.title' => 'required|string|max:255',
            'itemForm.kind' => 'nullable|in:' . implode(',', array_keys($format->agendaKinds())),
            'itemForm.description' => 'nullable|string',
            'itemForm.owner_user_id' => 'nullable|integer|exists:users,id',
            'itemForm.duration_minutes' => 'nullable|integer|min:1|max:1440',
            'itemForm.organization_entity_id' => 'nullable|integer',
        ];
        foreach (array_keys($format->agendaFields()) as $field) {
            $rules['itemForm.' . $field] = 'nullable|string';
        }
        $this->validate($rules);
        $allowed = array_merge(['title', 'kind', 'description', 'owner_user_id', 'duration_minutes', 'organization_entity_id'], array_keys($format->agendaFields()));
        $data = array_map(fn ($v) => $v === '' ? null : $v, array_intersect_key($this->itemForm, array_flip($allowed)));
        $data['title'] = trim((string) $data['title']);

        if ($this->editingItemId) {
            $this->child(ManagementBookAgendaItem::class, $this->editingItemId)->update($data);
        } else {
            $data['position'] = (int) $this->meeting->agendaItems()->max('position') + 1;
            $data['created_by'] = Auth::id();
            $this->meeting->agendaItems()->create($data);
        }
        $this->showItem = false;
    }

    public function moveItem(int $itemId, int $direction): void
    {
        $this->authorizeEdit();
        $items = $this->meeting->agendaItems()->get()->values();
        $index = $items->search(fn ($i) => $i->id === $itemId);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);
        if ($index === false || $target < 0 || $target >= $items->count()) {
            return;
        }
        $ordered = $items->all();
        [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];
        DB::transaction(function () use ($ordered) {
            foreach ($ordered as $pos => $item) {
                if ($item->position !== $pos + 1) {
                    $item->update(['position' => $pos + 1]);
                }
            }
        });
    }

    public function deleteItem(int $itemId): void
    {
        $this->child(ManagementBookAgendaItem::class, $itemId)->delete();
    }

    /** Entwurf eines Agenten (aus einem Signal) auf die Agenda übernehmen. */
    public function acceptProposal(int $itemId): void
    {
        $item = $this->child(ManagementBookAgendaItem::class, $itemId);
        $item->update(['proposal_status' => ManagementBookAgendaItem::PROPOSAL_ACCEPTED]);
    }

    /** Entwurf herausnehmen; wer den Vorschlag gemacht hat (z. B. Signals), hört auf das Ereignis. */
    public function rejectProposal(int $itemId): void
    {
        $item = $this->child(ManagementBookAgendaItem::class, $itemId);
        \Platform\ManagementBook\Events\AgendaProposalRejected::dispatch($item, auth()->id());
        $item->delete();
    }

    public function toggleCheck(int $itemId, string $check): void
    {
        if (! isset($this->format()->outcomeChecks()[$check])) {
            return;
        }
        $item = $this->child(ManagementBookAgendaItem::class, $itemId);
        $checks = $item->outcome_checks ?? [];
        $checks = in_array($check, $checks, true)
            ? array_values(array_diff($checks, [$check]))
            : array_values(array_unique([...$checks, $check]));
        $item->update(['outcome_checks' => $checks]);
    }

    // ── Beschlüsse ───────────────────────────────────────────

    public function openDecision(?int $decisionId = null, ?int $agendaItemId = null): void
    {
        $this->authorizeEdit();
        $this->editingDecisionId = $decisionId;
        $d = $decisionId ? $this->child(ManagementBookDecision::class, $decisionId) : null;
        $this->decisionForm = [
            'text' => $d?->text ?? '',
            'kind' => $d?->kind ?: $this->format()->defaultDecisionKind(),
            'status' => $d?->status?->value ?? DecisionStatus::OPEN->value,
            'owner_user_id' => $d?->owner_user_id,
            'due_date' => $d?->due_date?->toDateString(),
            'agenda_item_id' => $d?->agenda_item_id ?? $agendaItemId,
        ];
        $this->resetValidation();
        $this->showDecision = true;
    }

    public function saveDecision(): void
    {
        $this->authorizeEdit();
        $this->validate([
            'decisionForm.text' => 'required|string',
            'decisionForm.kind' => 'nullable|in:' . implode(',', array_keys($this->format()->decisionKinds())),
            'decisionForm.status' => 'required|in:' . implode(',', DecisionStatus::values()),
            'decisionForm.owner_user_id' => 'nullable|integer|exists:users,id',
            'decisionForm.due_date' => 'nullable|date',
            'decisionForm.agenda_item_id' => 'nullable|integer',
        ]);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $this->decisionForm);
        $data['text'] = trim((string) $data['text']);
        if ($data['agenda_item_id'] && ! $this->meeting->agendaItems()->whereKey($data['agenda_item_id'])->exists()) {
            $data['agenda_item_id'] = null;
        }
        if ($data['owner_user_id']) {
            $data['owner_agent_id'] = null;
        }

        if ($this->editingDecisionId) {
            $this->child(ManagementBookDecision::class, $this->editingDecisionId)->update($data);
        } else {
            $data['created_by'] = Auth::id();
            $this->meeting->decisions()->create($data);
        }
        $this->showDecision = false;
    }

    public function setDecisionStatus(int $decisionId, string $status): void
    {
        if (DecisionStatus::tryFrom($status)) {
            $this->child(ManagementBookDecision::class, $decisionId)->update(['status' => $status]);
        }
    }

    public function deleteDecision(int $decisionId): void
    {
        $this->child(ManagementBookDecision::class, $decisionId)->delete();
    }

    // ── Verschieben in andere Sitzung ────────────────────────

    /** Agenda-Punkt (mit Beschlüssen und Unterlagen) oder Beschluss in eine andere Sitzung des Books verschieben. */
    public function openMove(string $type, int $id): void
    {
        $this->authorizeEdit();
        $type = $type === 'decision' ? 'decision' : 'agenda_item';
        $model = $this->child($type === 'decision' ? ManagementBookDecision::class : ManagementBookAgendaItem::class, $id);
        $format = $this->format();
        $this->moveTargets = app(MeetingMoveService::class)->targets($this->meeting, Auth::user())
            ->map(fn (ManagementBookMeeting $m) => ['value' => $m->id, 'label' => MeetingMoveService::label($m)])->all();
        $this->moveForm = [
            'type' => $type,
            'id' => $model->id,
            'title' => $type === 'decision' ? \Illuminate\Support\Str::limit((string) $model->text, 80) : $model->title,
            'meeting_id' => null,
            'kind' => $model->kind ?: ($type === 'decision' ? $format->defaultDecisionKind() : $format->defaultAgendaKind()),
        ];
        $this->resetValidation();
        $this->showMove = true;
    }

    /** Zielsitzung gewählt: passt die Art dort nicht, Standard-Art des Zielformats vorschlagen. */
    public function updatedMoveForm($value, $key): void
    {
        if ($key !== 'meeting_id' || ! ($target = $this->moveTarget())) {
            return;
        }
        $to = CommitteeFormat::for($target->committee?->type);
        $kinds = $this->moveForm['type'] === 'decision' ? $to->decisionKinds() : $to->agendaKinds();
        if (! isset($kinds[$this->moveForm['kind'] ?? ''])) {
            $this->moveForm['kind'] = (string) array_key_first($kinds);
        }
    }

    protected function moveTarget(): ?ManagementBookMeeting
    {
        $id = (int) ($this->moveForm['meeting_id'] ?? 0);

        return $id ? ManagementBookMeeting::where('team_id', $this->meeting->team_id)->with('committee')->find($id) : null;
    }

    public function saveMove(): void
    {
        $this->authorizeEdit();
        $this->validate([
            'moveForm.meeting_id' => 'required|integer',
            'moveForm.kind' => 'nullable|string|max:40',
        ], [], ['moveForm.meeting_id' => 'Zielsitzung']);
        $target = $this->moveTarget();
        if (! $target || ! Gate::allows('update', $target)) {
            $this->addError('moveForm.meeting_id', 'Zielsitzung nicht gefunden oder kein Schreibrecht.');

            return;
        }
        $service = app(MeetingMoveService::class);
        $attributes = ['kind' => $this->moveForm['kind'] ?: null];
        try {
            if ($this->moveForm['type'] === 'decision') {
                $service->moveDecision($this->child(ManagementBookDecision::class, (int) $this->moveForm['id']), $target, $attributes);
            } else {
                $service->moveAgendaItem($this->child(ManagementBookAgendaItem::class, (int) $this->moveForm['id']), $target, $attributes);
            }
        } catch (ManagementBookException $e) {
            $this->addError('moveForm.meeting_id', $e->getMessage());

            return;
        }
        $this->showMove = false;
    }

    // ── Teilnehmer ───────────────────────────────────────────

    /** Gremiumsmitglieder übernehmen (mit Knoten: Personen/Agenten am Gremien-Knoten, auch ohne Plattform-Konto). */
    public function adoptMembers(): void
    {
        $this->authorizeEdit();
        $committee = $this->meeting->committee;
        if (! $committee) {
            return;
        }
        $existing = $this->meeting->attendees()->get();
        foreach (app(CommitteeNodeService::class)->members($committee) as $m) {
            $already = $existing->first(fn ($a) => ($m['user_id'] && $a->user_id === $m['user_id'])
                || ($m['agent_id'] && $a->agent_id === $m['agent_id'])
                || ($m['entity_id'] && ! $m['user_id'] && ! $m['agent_id'] && (int) $a->organization_entity_id === $m['entity_id']));
            if ($already) {
                continue;
            }
            $this->meeting->attendees()->create([
                'user_id' => $m['user_id'],
                'agent_id' => $m['agent_id'],
                'organization_entity_id' => ($m['user_id'] || $m['agent_id']) ? null : $m['entity_id'],
                'role' => $m['role'] === 'agent' ? 'member' : $m['role'],
                'attended' => false,
            ]);
        }
    }

    public function openAttendee(): void
    {
        $this->authorizeEdit();
        $this->attendeeForm = ['user_id' => null, 'role' => 'member'];
        $this->resetValidation();
        $this->showAttendee = true;
    }

    public function addAttendee(): void
    {
        $this->authorizeEdit();
        $this->validate([
            'attendeeForm.user_id' => 'required|integer|exists:users,id',
            'attendeeForm.role' => 'nullable|string|max:50',
        ]);
        $user = \Platform\Core\Models\User::find((int) $this->attendeeForm['user_id']);
        $col = ($user->type ?? null) === 'ai_user' ? 'agent_id' : 'user_id';
        $exists = $this->meeting->attendees()->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('agent_id', $user->id))->exists();
        if (! $exists) {
            $this->meeting->attendees()->create([$col => $user->id, 'role' => $this->attendeeForm['role'] ?: null, 'attended' => false]);
        }
        $this->showAttendee = false;
    }

    public function toggleAttended(int $attendeeId): void
    {
        $a = $this->child(ManagementBookMeetingAttendee::class, $attendeeId);
        $a->update(['attended' => ! $a->attended]);
    }

    public function removeAttendee(int $attendeeId): void
    {
        $this->child(ManagementBookMeetingAttendee::class, $attendeeId)->delete();
    }

    // ── Protokoll ────────────────────────────────────────────

    public function openMinutes(?int $minutesId = null): void
    {
        $this->authorizeEdit();
        $this->editingMinutesId = $minutesId;
        $min = $minutesId ? $this->child(ManagementBookMinutes::class, $minutesId) : null;
        $this->minutesForm = ['content' => $min?->content ?? $this->minutesTemplate()];
        $this->showMinutes = true;
    }

    /** Vorschlag aus der Agenda (nur Vorbelegung im Editor, nichts wird automatisch gespeichert). */
    protected function minutesTemplate(): string
    {
        $lines = ['# Protokoll ' . $this->meeting->title, ''];
        foreach ($this->meeting->agendaItems as $i => $item) {
            $lines[] = '## ' . ($i + 1) . '. ' . $item->title;
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    public function saveMinutes(): void
    {
        $this->authorizeEdit();
        $this->validate(['minutesForm.content' => 'nullable|string']);
        if ($this->editingMinutesId) {
            $this->child(ManagementBookMinutes::class, $this->editingMinutesId)->update(['content' => $this->minutesForm['content']]);
        } else {
            $this->meeting->minutes()->create(['content' => $this->minutesForm['content'], 'created_by' => Auth::id()]);
        }
        $this->showMinutes = false;
    }

    public function toggleMinutesApproval(int $minutesId): void
    {
        $min = $this->child(ManagementBookMinutes::class, $minutesId);
        $min->update($min->approved_at
            ? ['approved_at' => null, 'approved_by' => null]
            : ['approved_at' => now(), 'approved_by' => Auth::id()]);
    }

    public function deleteMinutes(int $minutesId): void
    {
        $this->child(ManagementBookMinutes::class, $minutesId)->delete();
    }

    // ── Unterlagen ───────────────────────────────────────────

    public function openDocument(): void
    {
        $this->authorizeEdit();
        $this->documentForm = ['title' => '', 'type' => '', 'agenda_item_id' => null];
        $this->resetValidation();
        $this->showDocument = true;
    }

    public function saveDocument(): void
    {
        $this->authorizeEdit();
        $this->validate([
            'documentForm.title' => 'required|string|max:255',
            'documentForm.type' => 'nullable|string|max:100',
            'documentForm.agenda_item_id' => 'nullable|integer',
        ]);
        $agendaId = $this->documentForm['agenda_item_id'] ?: null;
        if ($agendaId && ! $this->meeting->agendaItems()->whereKey($agendaId)->exists()) {
            $agendaId = null;
        }
        $this->meeting->documents()->create([
            'title' => trim($this->documentForm['title']),
            'type' => $this->documentForm['type'] ?: null,
            'agenda_item_id' => $agendaId,
            'created_by' => Auth::id(),
        ]);
        $this->showDocument = false;
    }

    public function deleteDocument(int $documentId): void
    {
        $this->child(ManagementBookDocument::class, $documentId)->delete();
    }

    // ── Zeit ─────────────────────────────────────────────────

    /** Zeiterfassung der Organisation vorhanden? (Buchung auf die Sitzung rollt zum Gremien-Knoten hoch) */
    public static function timeTrackingAvailable(): bool
    {
        return class_exists(\Platform\Organization\Models\OrganizationTimeEntry::class)
            && class_exists(\Platform\Organization\Services\StoreTimeEntry::class);
    }

    public function openTime(): void
    {
        Gate::authorize('view', $this->meeting);
        $this->timeForm = [
            'minutes' => (int) ($this->meeting->duration_minutes ?: 60),
            'work_date' => ($this->meeting->scheduled_at && $this->meeting->scheduled_at->isPast() ? $this->meeting->scheduled_at : now())->format('Y-m-d'),
            'note' => '',
        ];
        $this->resetValidation();
        $this->showTime = true;
    }

    /** Eigene Zeit auf die Sitzung buchen (Vorbereitung, Teilnahme, Nachbereitung). */
    public function bookTime(): void
    {
        Gate::authorize('view', $this->meeting);
        abort_unless(self::timeTrackingAvailable(), 404);
        $this->validate([
            'timeForm.minutes' => 'required|integer|min:1|max:1440',
            'timeForm.work_date' => 'required|date',
            'timeForm.note' => 'nullable|string|max:500',
        ]);
        app(\Platform\Organization\Services\StoreTimeEntry::class)->store([
            'team_id' => (int) $this->meeting->team_id,
            'user_id' => (int) Auth::id(),
            'context_type' => ManagementBookMeeting::class,
            'context_id' => (int) $this->meeting->id,
            'work_date' => $this->timeForm['work_date'],
            'minutes' => (int) $this->timeForm['minutes'],
            'note' => trim((string) $this->timeForm['note']) ?: ('Sitzung: ' . $this->meeting->title),
            'metadata' => ['source' => 'management_book_meeting'],
        ]);
        $this->showTime = false;
    }

    /** @return array{total:int,mine:int,people:int} Minuten auf dieser Sitzung */
    protected function timeSummary(): array
    {
        if (! self::timeTrackingAvailable()) {
            return ['total' => 0, 'mine' => 0, 'people' => 0];
        }
        $q = \Platform\Organization\Models\OrganizationTimeEntry::query()
            ->where('context_type', ManagementBookMeeting::class)->where('context_id', $this->meeting->id);

        return [
            'total' => (int) (clone $q)->sum('minutes'),
            'mine' => (int) (clone $q)->where('user_id', Auth::id())->sum('minutes'),
            'people' => (int) (clone $q)->distinct()->count('user_id'),
        ];
    }

    // ── Render ───────────────────────────────────────────────

    public function render()
    {
        $meeting = $this->meeting->fresh([
            'committee.book:id,title,team_id',
            'committee.members',
            'committee.organizationNode',
            'agendaItems.ownerUser:id,name',
            'decisions.ownerUser:id,name',
            'decisions.ownerAgent:id,name',
            'attendees.user:id,name',
            'attendees.agent:id,name',
            'attendees.person:id,name',
            'minutes.approver:id,name',
            'documents',
        ]);
        $this->meeting = $meeting;

        $items = $meeting->agendaItems;
        $format = CommitteeFormat::for($meeting->committee?->type);

        $entityIds = $items->pluck('organization_entity_id')->filter()->unique();
        $teamId = $meeting->committee?->book?->team_id ?? $meeting->team_id;

        $documentFiles = [];
        foreach ($meeting->documents as $doc) {
            try {
                $documentFiles[$doc->id] = $doc->fileReferences()->with('contextFile')->get()
                    ->map(fn ($ref) => $ref->contextFile?->original_name)->filter()->values()->all();
            } catch (\Throwable) {
                $documentFiles[$doc->id] = [];
            }
        }

        return view('management-book::livewire.meeting.show', [
            'meeting' => $meeting,
            'committee' => $meeting->committee,
            'timeAvailable' => self::timeTrackingAvailable(),
            'time' => $this->timeSummary(),
            'committeeHasMembers' => $meeting->committee ? app(CommitteeNodeService::class)->members($meeting->committee)->isNotEmpty() : false,
            'book' => $meeting->committee?->book,
            'items' => $items,
            'decisions' => $meeting->decisions->sortBy(fn ($d) => [$d->status?->value === 'open' ? 0 : 1, $d->due_date?->timestamp ?? PHP_INT_MAX])->values(),
            'format' => $format,
            'capability' => $format->assess($items),
            'entityNames' => $entityIds->isEmpty() ? collect() : OrganizationEntity::whereIn('id', $entityIds)->pluck('name', 'id'),
            'documentFiles' => $documentFiles,
            'canEdit' => Gate::allows('update', $meeting),
            'checks' => $format->outcomeChecks(),
            'agendaKindOptions' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($format->agendaKinds()), $format->agendaKinds()),
            'decisionKindOptions' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($format->decisionKinds()), $format->decisionKinds()),
            'statusOptions' => MeetingStatus::cases(),
            'decisionStatusOptions' => array_map(fn ($s) => ['value' => $s->value, 'label' => $s->label()], DecisionStatus::cases()),
            'userOptions' => $this->teamUsers($meeting->team_id),
            'entityOptions' => OrganizationEntity::where('team_id', $teamId)->orderBy('name')->limit(300)->get(['id', 'name'])
                ->map(fn ($e) => ['value' => $e->id, 'label' => $e->name])->all(),
            'moveKindOptions' => $this->moveKindOptions(),
            'itemOptions' => $items->map(fn ($i, $k) => ['value' => $i->id, 'label' => ($k + 1) . '. ' . $i->title])->values()->all(),
        ])->layout('platform::layouts.app');
    }

    /** Arten im Format der gewählten Zielsitzung (Verschieben-Dialog). */
    protected function moveKindOptions(): array
    {
        $target = $this->showMove ? $this->moveTarget() : null;
        if (! $target) {
            return [];
        }
        $to = CommitteeFormat::for($target->committee?->type);
        $kinds = $this->moveForm['type'] === 'decision' ? $to->decisionKinds() : $to->agendaKinds();

        return array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys($kinds), $kinds);
    }

    protected function teamUsers(int $teamId): array
    {
        $ids = DB::table('team_user')->where('team_id', $teamId)->pluck('user_id');

        return \Platform\Core\Models\User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($u) => ['value' => $u->id, 'label' => $u->name])->all();
    }

    public static function decisionBadge(?DecisionStatus $s): string
    {
        return match ($s) {
            DecisionStatus::IMPLEMENTED => 'success',
            DecisionStatus::DISCARDED => 'neutral',
            default => 'warning',
        };
    }
}
