<?php

declare(strict_types=1);

namespace App\Catalog;

use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Layout;

/**
 * Adds the fields a retail catalog needs to the Product class: sale price, image gallery, tags,
 * size, documents (datasheets, manuals, videos), and variants. Existing fields are left as they are, so this is safe to run again.
 */
final class ProductClassExtender
{
    /** field => [panel it goes into, factory] */
    private function fields(): array
    {
        return [
            'salePrice' => ['pricing', fn () => $this->field(new Data\Numeric(), ['name' => 'salePrice', 'title' => 'Sale price (EUR)', 'decimalPrecision' => 2, 'decimalSize' => 12])],
            'gallery' => ['images', fn () => $this->field(new Data\ImageGallery(), ['name' => 'gallery', 'title' => 'Gallery'])],
            'tags' => ['general', fn () => $this->field(new Data\Multiselect(), ['name' => 'tags', 'title' => 'Tags', 'options' => []])],
            'size' => ['logistics', fn () => $this->field(new Data\Input(), ['name' => 'size', 'title' => 'Size', 'width' => 200])],
            'documents' => ['images', fn () => $this->field(new Data\ManyToManyRelation(), [
                'name' => 'documents',
                'title' => 'Datasheets, manuals & videos',
                'assetsAllowed' => true,
                'assetTypes' => [['assetTypes' => 'document'], ['assetTypes' => 'video']],
                'objectsAllowed' => false,
                'documentsAllowed' => false,
            ])],
        ];
    }

    /**
     * @param array<string, array<string, string>> $options per multiselect field: value => label, added to its options
     */
    public function extend(ClassDefinition $class, array $options = []): void
    {
        $root = $class->getLayoutDefinitions();
        foreach ($this->fields() as $name => [$panelName, $make]) {
            if ($class->getFieldDefinition($name)) {
                continue;
            }
            $panel = $this->find($root, $panelName);
            ($panel instanceof Layout ? $panel : $this->firstPanel($root))->addChild($make());
        }

        foreach ($options as $fieldName => $values) {
            $field = $this->find($root, $fieldName);
            if (!$field instanceof Data\Multiselect) {
                continue;
            }
            $current = $field->getOptions() ?? [];
            $known = array_column($current, 'value');
            foreach ($values as $value => $label) {
                if (!\in_array((string) $value, $known, true)) {
                    $current[] = ['key' => $label, 'value' => (string) $value];
                    $known[] = (string) $value;
                }
            }
            $field->setOptions($current);
        }

        $class->setAllowInherit(true);
        $class->setAllowVariants(true);
        $class->setLayoutDefinitions($root);
        $class->save();
    }

    private function find(Layout $node, string $name): mixed
    {
        foreach ($node->getChildren() as $child) {
            if ($child->getName() === $name) {
                return $child;
            }
            if ($child instanceof Layout && ($found = $this->find($child, $name))) {
                return $found;
            }
        }

        return null;
    }

    private function firstPanel(Layout $root): Layout
    {
        foreach ($root->getChildren() as $child) {
            if ($child instanceof Layout\Tabpanel && ($first = $child->getChildren()[0] ?? null) instanceof Layout) {
                return $first;
            }
        }

        return $root;
    }

    private function field(object $field, array $props): object
    {
        foreach ($props as $prop => $value) {
            $field->{'set' . ucfirst($prop)}($value);
        }

        return $field;
    }
}
