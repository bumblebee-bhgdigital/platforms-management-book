<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesMeetingChildren;

class ListMeetingAttendeesTool implements ToolContract, ToolMetadataContract
{
    use HandlesMeetingChildren;

    public function getName(): string
    {
        return 'management-book.meeting_attendees.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/meeting_attendees - Listet Teilnehmer von Sitzungen (nur sichtbare). Einzelner Eintrag: id. Filter: meeting_id, user_id, agent_id, attended, search (Rolle), limit/offset.';
    }

    public function getSchema(): array
    {
        return $this->childListSchema('attendee');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runChildList('attendee', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('meeting_attendees', 'GET');
        $meta['tags'] = ['management-book', 'meetings', 'meeting_attendees', 'get'];
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'team_id' => ['type' => 'integer'],
            'meeting_id' => ['type' => 'integer'],
            'user_id' => ['type' => ['integer', 'null']],
            'agent_id' => ['type' => ['integer', 'null']],
            'organization_entity_id' => ['type' => ['integer', 'null'], 'description' => 'Personen-Knoten (Teilnehmer ohne Plattform-Konto).'],
            'name' => ['type' => ['string', 'null']],
            'role' => ['type' => ['string', 'null']],
            'attended' => ['type' => 'boolean'],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {attendee}. Sonst Liste {meeting_attendees,total,team_id}.',
            'properties' => [
                'meeting_attendees' => ['type' => 'array', 'items' => $item],
                'attendee' => $item + ['description' => 'Nur bei Abfrage per id.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
