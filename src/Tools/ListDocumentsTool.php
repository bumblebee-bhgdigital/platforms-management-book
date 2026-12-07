<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesMeetingChildren;

class ListDocumentsTool implements ToolContract, ToolMetadataContract
{
    use HandlesMeetingChildren;

    public function getName(): string
    {
        return 'management-book.documents.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/documents - Listet Unterlagen von Sitzungen (nur sichtbare) inkl. verknüpfter Core-ContextFiles (files). Einzelne Unterlage: id. Filter: meeting_id, agenda_item_id, search, limit/offset.';
    }

    public function getSchema(): array
    {
        return $this->childListSchema('document');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runChildList('document', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('documents', 'GET');
        $meta['tags'] = ['management-book', 'meetings', 'documents', 'get'];
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'uuid' => ['type' => 'string'],
            'team_id' => ['type' => 'integer'],
            'meeting_id' => ['type' => 'integer'],
            'agenda_item_id' => ['type' => ['integer', 'null']],
            'title' => ['type' => ['string', 'null']],
            'type' => ['type' => ['string', 'null']],
            'files' => ['type' => 'array', 'description' => 'Verknüpfte Core-ContextFiles.', 'items' => ['type' => 'object', 'properties' => [
                'reference_id' => ['type' => 'integer'],
                'context_file_id' => ['type' => ['integer', 'null']],
                'file_name' => ['type' => ['string', 'null']],
                'mime_type' => ['type' => ['string', 'null']],
                'file_size' => ['type' => ['integer', 'null']],
            ]]],
            'created_by' => ['type' => ['integer', 'null']],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {document}. Sonst Liste {documents,total,team_id}.',
            'properties' => [
                'documents' => ['type' => 'array', 'items' => $item],
                'document' => $item + ['description' => 'Nur bei Abfrage per id.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
