<?php

namespace Platform\ManagementBook\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\ManagementBook\Tools\Concerns\HandlesFocusAreaItems;

class ListVisionImagesTool implements ToolContract, ToolMetadataContract
{
    use HandlesFocusAreaItems;

    public function getName(): string
    {
        return 'management-book.vision_images.GET';
    }

    public function getDescription(): string
    {
        return 'GET /management-book/vision_images - Listet Zielbilder (nur sichtbare Books), nach Fokusraum/Reihenfolge sortiert. Einzelnes Element: id=<id>. Filter: management_book_id, focus_area_id, search, limit/offset.';
    }

    public function getSchema(): array
    {
        return $this->itemListSchema('vision_image');
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        return $this->runItemList('vision_image', $arguments, $context);
    }

    public function getMetadata(): array
    {
        $meta = $this->toolMetadata('vision_images', 'GET');
        $item = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'integer'],
            'uuid' => ['type' => 'string'],
            'team_id' => ['type' => 'integer'],
            'management_book_id' => ['type' => ['integer', 'null']],
            'focus_area_id' => ['type' => ['integer', 'null']],
            'title' => ['type' => ['string', 'null']],
            'description' => ['type' => ['string', 'null']],
            'central_question' => ['type' => ['string', 'null']],
            'order' => ['type' => 'integer'],
            'created_by' => ['type' => ['integer', 'null']],
            'created_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
            'updated_at' => ['type' => ['string', 'null'], 'description' => 'ISO8601.'],
        ]];
        $meta['output_schema'] = [
            'type' => 'object',
            'description' => 'Bei id nur {vision_image}. Sonst Liste {vision_images,total,team_id}.',
            'properties' => [
                'vision_images' => ['type' => 'array', 'items' => $item],
                'vision_image' => $item + ['description' => 'Nur bei Abfrage per id.'],
                'total' => ['type' => 'integer', 'description' => 'Gesamtzahl vor Paginierung.'],
                'team_id' => ['type' => 'integer'],
            ],
        ];

        return $meta;
    }
}
