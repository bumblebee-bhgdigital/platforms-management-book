<?php

namespace Platform\ManagementBook\Formats;

use Platform\ManagementBook\Enums\CommitteeType;

/**
 * Wochenrunde: alle der Einheit, einmal pro Woche (typisch Montag). Ausrichtung statt Entscheidung: Was zählt diese
 * Woche, wo braucht jemand Hilfe, was ist aufgekommen (Signale, Beschlüsse des LA)? Kein Entscheidungsgremium –
 * Ergebnisse sind Absprachen und Aufgaben. Erfolg = jeder weiß, was diese Woche zählt und wo er Hilfe bekommt.
 */
class WeeklyMeetingFormat extends CommitteeFormat
{
    public function type(): CommitteeType
    {
        return CommitteeType::WEEKLY_MEETING;
    }

    public function name(): string
    {
        return 'Ausrichtung';
    }

    public function summary(): string
    {
        return 'Wöchentliche Runde aller in der Einheit: Was zählt diese Woche, wo braucht jemand Hilfe, was ist aufgekommen (Signale, Beschlüsse des Lenkungsausschusses). Kein Entscheidungsgremium – reguliert wird im Lenkungsausschuss.';
    }

    public function question(): string
    {
        return 'Weiß nach der Runde jeder, was diese Woche zählt und wo er Hilfe bekommt?';
    }

    public function agendaKinds(): array
    {
        return ['update' => 'Lage & Woche', 'help' => 'Wo brauche ich Hilfe?', self::INFO => 'Information'];
    }

    public function decisionKinds(): array
    {
        return ['agreement' => 'Absprache', 'task' => 'Aufgabe'];
    }

    public function agendaFields(): array
    {
        return [
            'observation' => ['no' => '1', 'label' => 'Lage – was ist los, was ist aufgekommen?', 'placeholder' => 'z. B. Zwei Großaufträge diese Woche, Signal aus dem Vertrieb zu Lieferzeiten'],
            'goal' => ['no' => '2', 'label' => 'Diese Woche – was zählt, wo brauche ich Hilfe?', 'placeholder' => 'z. B. Auslieferung Donnerstag sichern – brauche zwei Leute für Freitagvormittag'],
        ];
    }

    public function outcomeChecks(): array
    {
        return [
            'week_priorities_clear' => 'Die Prioritäten der Woche sind klar',
            'help_requests_taken' => 'Hilfegesuche sind aufgenommen – jemand kümmert sich',
            'blockers_named' => 'Hindernisse sind benannt (und ggf. an den LA gegeben)',
        ];
    }

    public function outcome(): array
    {
        return [
            'stat' => 'Ausrichtung',
            'title' => 'Nach der Runde – was trifft zu?',
            'question' => 'Maßstab: Weiß nach der Runde jeder, was diese Woche zählt und wo er Hilfe bekommt?',
            'pending' => 'nach der Runde bewerten',
            'verdicts' => ['Ausgerichtet', 'Teilweise ausgerichtet', 'Eher Bericht als Ausrichtung'],
        ];
    }

    public function texts(): array
    {
        return [
            'agenda_intro' => 'In der Wochenrunde geht es um die Woche: Was ist los, was zählt, wo braucht jemand Hilfe? Was zwischen den Einheiten klemmt, gehört in den Lenkungsausschuss, Richtungsfragen ins Strategiemeeting.',
            'decision_intro' => 'Ergebnisse sind Absprachen und Aufgaben – jeweils mit einer Person und, wo nötig, einer Frist.',
            'empty_agenda' => '„Woche 48 – zwei Großaufträge, Auslieferung Donnerstag. Wer hilft Freitagvormittag beim Abbau?“',
            'unguided' => 'ohne Einordnung – aufklappen, Lage und Wochenfokus festhalten',
            'guide_title' => 'Einordnung – Lage und Woche',
            'guide_button' => 'Einordnung bearbeiten',
        ];
    }

    public function flow(?string $status): ?array
    {
        return match ($status) {
            'planned' => ['icon' => 'heroicon-o-pencil-square', 'title' => 'Vorbereiten', 'text' => 'Kurz sammeln: Was steht diese Woche an, welche Signale und LA-Beschlüsse sind aufgekommen, wer braucht Hilfe?'],
            'prepared' => ['icon' => 'heroicon-o-chat-bubble-left-right', 'title' => 'Durchführen', 'text' => 'Reihum: Lage, Wochenfokus, Hilfegesuche. Hilfe direkt vergeben – keine langen Diskussionen.'],
            'held' => ['icon' => 'heroicon-o-clipboard-document-check', 'title' => 'Nachbereiten', 'text' => 'Absprachen und Aufgaben festhalten. Was sich in der Runde nicht lösen lässt, an den Lenkungsausschuss geben.'],
            'cancelled' => ['icon' => 'heroicon-o-x-circle', 'title' => 'Abgesagt', 'text' => 'Die Wochenprioritäten trotzdem kurz schriftlich teilen; offene Hilfegesuche in die nächste Runde übernehmen.'],
            default => null,
        };
    }

    public function stance(): ?array
    {
        return null;
    }

    public function guideArea(): string
    {
        return 'meeting_weekly';
    }
}
