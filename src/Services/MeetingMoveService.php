<?php

namespace Platform\ManagementBook\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Platform\Core\Models\User;
use Platform\ManagementBook\Exceptions\ManagementBookException;
use Platform\ManagementBook\Formats\CommitteeFormat;
use Platform\ManagementBook\Models\ManagementBookAgendaItem;
use Platform\ManagementBook\Models\ManagementBookDecision;
use Platform\ManagementBook\Models\ManagementBookDocument;
use Platform\ManagementBook\Models\ManagementBookMeeting;

/**
 * „Verschieben in Sitzung“: Agenda-Punkte und Beschlüsse wandern in eine andere Sitzung desselben Teams
 * (auch in ein anderes Gremium oder Book). Genutzt vom MCP-Tool (agenda_items/decisions.PUT move_to_meeting_id)
 * und von der Sitzungsseite.
 *
 * Wie ManagementBookService autorisiert der Service NICHT – Sichtbarkeit und Schreibrecht auf Quelle und Ziel
 * prüft die Grenze (Tool, Livewire). Er hält die Fachregeln:
 * - Arten (kind) gelten im Format der ZIEL-Sitzung. Passt die bisherige Art nicht und wird keine neue mitgegeben,
 *   schlägt der Umzug fehl (mit den erlaubten Arten). Eine leere Art zählt als Standard-Art der Quelle.
 * - Ein Agenda-Punkt nimmt seine Beschlüsse und Unterlagen mit; passt ein mitwandernder Beschluss nicht ins
 *   Zielformat, schlägt der ganze Umzug fehl (Transaktion). Position = Ende der Ziel-Agenda, sofern nicht angegeben.
 * - Ein Beschluss allein verliert seinen Agenda-Punkt, wenn der in der alten Sitzung bleibt; ein mitgegebener
 *   agenda_item_id muss zur Zielsitzung gehören.
 */
class MeetingMoveService
{
    /**
     * @param array<string,mixed> $attributes weitere Felder, die zusammen mit dem Umzug geschrieben werden (kind, position, …)
     * @return array{item:ManagementBookAgendaItem, decisions:int, documents:int}
     */
    public function moveAgendaItem(ManagementBookAgendaItem $item, ManagementBookMeeting $target, array $attributes = []): array
    {
        $this->guardTarget($item->meeting_id, (int) $item->team_id, $target);
        $from = $this->formatOf($item->meeting_id);
        $to = $this->formatOf($target->id);

        $attributes = $this->resolveKind(
            $attributes, $item->kind, $from->defaultAgendaKind(), $from, $to,
            $to->agendaKinds(), fn (?string $k) => $to->validateAgendaKind($k), "Agenda-Punkt #{$item->id}",
        );
        if (! isset($attributes['position'])) {
            $attributes['position'] = (int) ManagementBookAgendaItem::query()->where('meeting_id', $target->id)->max('position') + 1;
        }

        // Mitwandernde Beschlüsse: Art im Zielformat prüfen, leere Art (Standard der Quelle) festschreiben
        $decisions = ManagementBookDecision::withTrashed()->where('agenda_item_id', $item->id)->get(['id', 'kind', 'deleted_at']);
        $invalid = [];
        $fillKinds = [];
        foreach ($decisions as $d) {
            $effective = $d->kind ?: $from->defaultDecisionKind();
            if (! isset($to->decisionKinds()[$effective])) {
                if (! $d->trashed()) {
                    $invalid[] = "#{$d->id} ({$effective})";
                }
            } elseif (! $d->kind && $from->key() !== $to->key()) {
                $fillKinds[$d->id] = $effective;
            }
        }
        if ($invalid !== []) {
            throw new ManagementBookException(
                'Beschluss/Beschlüsse ' . implode(', ', $invalid) . " zu Agenda-Punkt #{$item->id} passen nicht zum Format {$to->type()->label()} der Zielsitzung #{$target->id}. "
                . 'Erlaubt: ' . implode(', ', array_keys($to->decisionKinds())) . '. Art der Beschlüsse zuerst ändern oder den Beschluss vom Punkt lösen.'
            );
        }

        return DB::transaction(function () use ($item, $target, $attributes, $fillKinds) {
            $item->update(array_merge($attributes, ['meeting_id' => $target->id]));
            $decisions = ManagementBookDecision::withTrashed()->where('agenda_item_id', $item->id)->update(['meeting_id' => $target->id]);
            foreach ($fillKinds as $id => $kind) {
                ManagementBookDecision::withTrashed()->whereKey($id)->update(['kind' => $kind]);
            }
            $documents = ManagementBookDocument::withTrashed()->where('agenda_item_id', $item->id)->update(['meeting_id' => $target->id]);

            return ['item' => $item->fresh(), 'decisions' => $decisions, 'documents' => $documents];
        });
    }

    /** @param array<string,mixed> $attributes weitere Felder, die zusammen mit dem Umzug geschrieben werden (kind, agenda_item_id, …) */
    public function moveDecision(ManagementBookDecision $decision, ManagementBookMeeting $target, array $attributes = []): ManagementBookDecision
    {
        $this->guardTarget($decision->meeting_id, (int) $decision->team_id, $target);
        $from = $this->formatOf($decision->meeting_id);
        $to = $this->formatOf($target->id);

        $attributes = $this->resolveKind(
            $attributes, $decision->kind, $from->defaultDecisionKind(), $from, $to,
            $to->decisionKinds(), fn (?string $k) => $to->validateDecisionKind($k), "Beschluss #{$decision->id}",
        );

        if (array_key_exists('agenda_item_id', $attributes) && ! empty($attributes['agenda_item_id'])) {
            $belongs = ManagementBookAgendaItem::query()->where('meeting_id', $target->id)->whereKey((int) $attributes['agenda_item_id'])->exists();
            if (! $belongs) {
                throw new ManagementBookException("agenda_item_id {$attributes['agenda_item_id']} gehört nicht zur Zielsitzung #{$target->id}.");
            }
        } elseif (! array_key_exists('agenda_item_id', $attributes) && $decision->agenda_item_id) {
            // Der Agenda-Punkt bleibt in der alten Sitzung → Zuordnung lösen
            $attributes['agenda_item_id'] = null;
        }

        return DB::transaction(function () use ($decision, $target, $attributes) {
            $decision->update(array_merge($attributes, ['meeting_id' => $target->id]));

            return $decision->fresh();
        });
    }

    /**
     * Mögliche Zielsitzungen für die Sitzungsseite: andere Sitzungen desselben Books, in die der User schreiben darf,
     * neueste/kommende zuerst.
     *
     * @return Collection<int, ManagementBookMeeting>
     */
    public function targets(ManagementBookMeeting $from, User $user): Collection
    {
        $bookId = $from->committee?->management_book_id;
        if (! $bookId) {
            return collect();
        }

        return ManagementBookMeeting::query()
            ->where('team_id', $from->team_id)
            ->whereKeyNot($from->id)
            ->whereHas('committee', fn ($q) => $q->where('management_book_id', $bookId))
            ->with('committee')
            ->orderByRaw('scheduled_at IS NULL')
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->filter(fn (ManagementBookMeeting $m) => Gate::forUser($user)->allows('update', $m))
            ->values();
    }

    /** Anzeigename einer Zielsitzung: Gremium · Datum · Titel. */
    public static function label(ManagementBookMeeting $m): string
    {
        return implode(' · ', array_filter([
            $m->committee?->name,
            $m->scheduled_at?->format('d.m.Y') ?? 'ohne Termin',
            $m->title,
        ]));
    }

    // ── intern ───────────────────────────────────────────────

    private function guardTarget(?int $currentMeetingId, int $teamId, ManagementBookMeeting $target): void
    {
        if ((int) $target->team_id !== $teamId) {
            throw new ManagementBookException("Sitzung #{$target->id} gehört zu einem anderen Team.");
        }
        if ((int) $currentMeetingId === (int) $target->id) {
            throw new ManagementBookException("Liegt bereits in Sitzung #{$target->id}.");
        }
    }

    private function formatOf(?int $meetingId): CommitteeFormat
    {
        $type = $meetingId ? ManagementBookMeeting::withTrashed()->with('committee:id,type')->find($meetingId)?->committee?->type : null;

        return CommitteeFormat::for($type);
    }

    /**
     * Art im Zielformat: mitgegebene Art prüfen; sonst bisherige Art (leer = Standard der Quelle) übernehmen,
     * wenn sie im Ziel erlaubt ist – und bei Formatwechsel festschreiben, damit sie ihre Bedeutung behält.
     *
     * @param array<string,string> $allowed
     */
    private function resolveKind(array $attributes, ?string $current, string $sourceDefault, CommitteeFormat $from, CommitteeFormat $to, array $allowed, \Closure $validate, string $what): array
    {
        if (array_key_exists('kind', $attributes)) {
            $kind = $attributes['kind'] === null ? null : trim((string) $attributes['kind']);
            if ($message = $validate($kind)) {
                throw new ManagementBookException($message);
            }
            $attributes['kind'] = $kind === '' ? null : $kind;

            return $attributes;
        }

        $effective = $current ?: $sourceDefault;
        if (! isset($allowed[$effective])) {
            throw new ManagementBookException(
                "{$what} hat die Art „{$effective}“, die im Format {$to->type()->label()} der Zielsitzung nicht vorkommt. "
                . 'kind mit angeben – erlaubt: ' . implode(', ', array_keys($allowed)) . '.'
            );
        }
        if (! $current && $from->key() !== $to->key()) {
            $attributes['kind'] = $effective;
        }

        return $attributes;
    }
}
