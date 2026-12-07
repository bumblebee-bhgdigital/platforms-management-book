<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesMeetingChildren;

class ListAgendaItemsTool implements ToolContract, ToolMetadataContract
{
    use HandlesMeetingChildren;

    public function getName(): string
    {
        return 'management-book.agenda_items.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/agenda_items - Listet Agenda-Punkte von Sitzungen (nur sichtbare), nach Position sortiert. Einzelner Punkt: id. Filter: meeting_id, owner_user_id/owner_agent_id, search, limit/offset.';
    }

    public function getSchema(): array
    {
        return $this->childListSchema('agenda_item');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runChildList('agenda_item', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('agenda_items', 'GET');
        $meta['tags'] = ['management-book', 'meetings', 'agenda_items', 'get'];
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'uuid' => ['type' => 'string'],
            'team_id' => ['type' => 'integer'],
            'meeting_id' => ['type' => 'integer'],
            'position' => ['type' => ['integer', 'null']],
            'title' => ['type' => ['string', 'null']],
            'kind' => ['type' => ['string', 'null'], 'description' => 'Art je Gremienformat (Standard, wenn leer).'],
            'kind_label' => ['type' => ['string', 'null']],
            'description' => ['type' => ['string', 'null']],
            'owner_user_id' => ['type' => ['integer', 'null']],
            'owner_agent_id' => ['type' => ['integer', 'null']],
            'duration_minutes' => ['type' => ['integer', 'null']],
            'linked_object_type' => ['type' => ['string', 'null']],
            'linked_object_id' => ['type' => ['integer', 'null']],
            'goal' => ['type' => ['string', 'null']],
            'observation' => ['type' => ['string', 'null']],
            'obstacle' => ['type' => ['string', 'null']],
            'local_solution' => ['type' => ['string', 'null']],
            'system_support' => ['type' => ['string', 'null']],
            'organization_entity_id' => ['type' => ['integer', 'null']],
            'outcome_checks' => ['type' => 'array', 'items' => ['type' => 'string']],
            'proposal_status' => ['type' => ['string', 'null'], 'description' => 'draft|accepted|null.'],
            'local_solution_confirmed' => ['type' => 'boolean'],
            'created_by' => ['type' => ['integer', 'null']],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {agenda_item}. Sonst Liste {agenda_items,total,team_id}.',
            'properties' => [
                'agenda_items' => ['type' => 'array', 'items' => $item],
                'agenda_item' => $item + ['description' => 'Nur bei Abfrage per id.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
