<?php

declare(strict_types=1);

namespace App\Command;

use App\Catalog\ProductClassExtender;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\Version;
use Catlyn\Tool;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Vezo\CatlynWorkspaceBundle\Completeness\ChannelRepository;
use Vezo\CatlynWorkspaceBundle\Completeness\CompletenessStore;
use Vezo\CatlynWorkspaceBundle\Completeness\RuleRepository;
use Vezo\CatlynWorkspaceBundle\Config\ClassConfigRepository;
use Vezo\CatlynWorkspaceBundle\Icons\CatlynIcons;
use Vezo\CatlynWorkspaceBundle\Workflow\WorkflowService;

/**
 * Installs the demo computer store: categories, products with variants, product photos,
 * completeness rules for two channels, and a place in the review workflow for every product.
 *
 * The catalog in demo/data/catalog.json is original: brands, products and EANs are fictional.
 * The photos in demo/data/photos are public domain, see demo/data/CREDITS.md.
 * Run it again to update the demo data in place.
 */
#[AsCommand(name: 'app:demo:install', description: 'Install the Catlyn demo computer store (categories, products, variants and photos)')]
final class DemoInstallCommand extends Command
{
    private const CATALOG = __DIR__ . '/../../demo/data/catalog.json';
    private const PRODUCT_CLASS = '\\Catlyn\\Model\\DataObject\\Product';
    private const CATEGORY_CLASS = '\\Catlyn\\Model\\DataObject\\Category';

    /** Required fields with their weight: the web shop needs the full record, print the basics in English */
    private const COMPLETENESS = [
        ['channel' => 'webshop', 'locale' => '*', 'fields' => [
            ['field' => 'name', 'weight' => 3],
            ['field' => 'shortDescription', 'weight' => 2],
            ['field' => 'description', 'weight' => 2],
            ['field' => 'mainImage', 'weight' => 3],
            ['field' => 'gallery', 'weight' => 1],
            ['field' => 'price', 'weight' => 2],
            ['field' => 'ean', 'weight' => 2],
            ['field' => 'brand', 'weight' => 1],
            ['field' => 'categories', 'weight' => 2],
        ]],
        ['channel' => 'print', 'locale' => '*', 'fields' => [
            ['field' => 'name', 'weight' => 2],
            ['field' => 'description', 'weight' => 2],
            ['field' => 'mainImage', 'weight' => 2],
            ['field' => 'price', 'weight' => 1],
        ]],
    ];

    /** Categories whose products ship with a screen */
    private const FRAGILE = ['COMP-LAPTOP', 'COMP-MONITOR', 'MOBILE-PHONE', 'MOBILE-TABLET', 'MOBILE-WEAR'];

    /**
     * Where the products stand in the review workflow, one place per product in turn: most are
     * live, some wait for review or approval, a few are still drafts.
     */
    private const REVIEW = ['live', 'live', 'live', 'live', 'live', 'in_review', 'approved', 'live', 'draft', 'in_review'];

    private ProductClassExtender $extender;
    private string $dataDir = '';

    public function __construct(
        private ClassConfigRepository $configs,
        private ChannelRepository $channels,
        private RuleRepository $rules,
        private CompletenessStore $completeness,
        private WorkflowService $workflows,
        private Connection $db,
    ) {
        parent::__construct();
        $this->extender = new ProductClassExtender();
    }

    protected function configure(): void
    {
        $this->addOption('catalog', null, InputOption::VALUE_REQUIRED, 'Path to the catalog JSON', self::CATALOG);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = (string) $input->getOption('catalog');
        $catalog = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
        $this->dataDir = \dirname($file);

        $product = ClassDefinition::getByName('Product');
        $category = ClassDefinition::getByName('Category');
        if (!$product || !$category) {
            $io->error('The Product and Category classes are missing. Run "bin/console catlyn:deployment:classes-rebuild -c" first.');

            return Command::FAILURE;
        }

        Version::disable();
        DataObject::setHideUnpublished(false);

        $tags = array_values(array_unique(array_merge(...array_map(fn ($p) => $p['tags'], $catalog['products']))));
        $colors = array_values(array_unique(array_merge(...array_map(fn ($p) => $p['colors'], $catalog['products']))));
        $this->extender->extend($product, [
            'colors' => array_combine($colors, array_map('ucfirst', $colors)),
            'tags' => array_combine($tags, $tags),
        ]);
        foreach ([[$product, 'product'], [$category, 'category']] as [$class, $icon]) {
            if ($class->getIcon() !== CatlynIcons::url($icon)) {
                $class->setIcon(CatlynIcons::url($icon));
                $class->save();
            }
        }
        $workflow = $this->workflows->forClass('Product')[0]['name'] ?? null;
        $this->configs->save($product->getId(), $this->productLayout($workflow !== null));
        $this->channels->replace([
            ['code' => 'webshop', 'name' => 'Web shop'],
            ['code' => 'print', 'name' => 'Print catalogue', 'locales' => ['en']],
        ]);
        $this->rules->replace($product->getId(), self::COMPLETENESS);
        $io->writeln('Product class, workspace layout and completeness rules ready');

        $categories = $this->categories($catalog['categories'], $catalog['products']);
        $io->writeln(sprintf('%d categories', count($categories)));

        $folder = DataObject\Service::createFolderByPath('/Products');
        $io->progressStart(count($catalog['products']));
        $ids = [];
        foreach ($catalog['products'] as $i => $data) {
            $ids[] = $this->product($data, $i, $folder, $categories);
            $io->progressAdvance();
        }
        $io->progressFinish();

        if ($workflow !== null) {
            foreach ($ids as $i => $id) {
                $this->db->executeStatement(
                    'REPLACE INTO element_workflow_state (cid, ctype, place, workflow) VALUES (?, ?, ?, ?)',
                    [$id, 'object', self::REVIEW[$i % count(self::REVIEW)], $workflow]
                );
            }
            $io->writeln(sprintf('Products placed in the "%s" workflow', $workflow));
        }
        $this->completeness->rebuild($product);
        $io->writeln('Completeness calculated');

        $io->success(sprintf('Demo store installed: %d products, %d variants.', count($catalog['products']), array_sum(array_map(fn ($p) => count($p['variants'] ?? []), $catalog['products']))));

        return Command::SUCCESS;
    }

    /** @return array<string, DataObject\Concrete> category by code */
    private function categories(array $tree, array $products): array
    {
        $photoOf = [];
        foreach ($products as $p) {
            $photoOf[$p['category']] ??= $p['images'][0];
        }

        $root = DataObject\Service::createFolderByPath('/Categories');
        $out = [];
        foreach ($tree as $top) {
            $parent = $this->category($root, $top['code'], $top['name'], null, $this->photo($photoOf[$top['children'][0]['code']]));
            $out[$top['code']] = $parent;
            foreach ($top['children'] as $child) {
                $out[$child['code']] = $this->category($parent, $child['code'], $child['name'], $child['description'], $this->photo($photoOf[$child['code']]));
            }
        }

        return $out;
    }

    private function category(DataObject\AbstractObject $parent, string $code, string $name, ?string $description, Asset\Image $image): DataObject\Concrete
    {
        $key = DataObject\Service::getValidKey($name, 'object');
        $class = self::CATEGORY_CLASS;
        $obj = DataObject::getByPath($parent->getRealFullPath() . '/' . $key) ?? new $class();
        \assert($obj instanceof DataObject\Concrete);
        $obj->setParent($parent);
        $obj->setKey($key);
        $obj->set('code', $code);
        foreach (Tool::getValidLanguages() as $lang) {
            $obj->set('name', $name, $lang);
            $obj->set('description', $description, $lang);
        }
        $obj->set('image', $image);
        $obj->setPublished(true);
        $obj->save();

        return $obj;
    }

    private function product(array $d, int $i, DataObject\Folder $folder, array $categories): int
    {
        $images = array_map($this->photo(...), $d['images']);
        // a few products leave fields out on purpose, so completeness differs from product to product
        $gaps = array_flip($d['missing'] ?? []);
        $unless = static fn (string $field, mixed $value): mixed => isset($gaps[$field]) ? null : $value;

        $class = self::PRODUCT_CLASS;
        $p = DataObject::getByPath('/Products/' . $d['sku']) ?? new $class();
        \assert($p instanceof DataObject\Concrete);
        $p->setParent($folder);
        $p->setKey($d['sku']);
        $p->set('sku', $d['sku']);
        $p->set('ean', $unless('ean', $d['ean']));
        $p->set('mpn', strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $d['brand']), 0, 3)) . '-' . substr($d['ean'], -6));
        foreach (Tool::getValidLanguages() as $lang) {
            $p->set('name', $d['name'], $lang);
            $p->set('shortDescription', $lang === 'en' ? $unless('shortDescription', $d['shortDescription']) : null, $lang);
            $p->set('description', $lang === 'en' ? $unless('description', $d['description']) : null, $lang);
        }
        $p->set('brand', $unless('brand', $d['brand']));
        $p->set('manufacturer', $d['manufacturer']);
        $p->set('productType', 'single');
        $p->set('countryOfOrigin', $d['countryOfOrigin']);
        $p->set('launchDate', \Carbon\Carbon::now()->subDays($d['launchDaysAgo'])->startOfDay());
        $p->set('discontinued', false);
        $p->set('price', $d['price']);
        $p->set('salePrice', $d['salePrice']);
        $p->set('cost', number_format((float) $d['price'] * .6, 2, '.', ''));
        $p->set('vatRate', $d['vatRate']);
        $p->set('mainImage', $images[0]);
        $p->set('gallery', new DataObject\Data\ImageGallery(isset($gaps['gallery']) ? [] : array_map(fn ($img) => new DataObject\Data\Hotspotimage($img), \array_slice($images, 1))));
        $p->set('categories', isset($gaps['categories']) ? [] : [$categories[$d['category']]]);
        $p->set('colors', $d['colors']);
        $p->set('tags', $d['tags']);
        $p->set('fragile', \in_array($d['category'], self::FRAGILE, true));
        $p->set('availableFrom', \Carbon\Carbon::now()->subDays(max(0, $d['launchDaysAgo'] - 7))->startOfDay());
        $p->setPublished(true);
        if (!$p->getId()) {
            // spread over the last two months, so the dashboard has a history to show
            $p->setCreationDate(\Carbon\Carbon::now()->subDays($i % 60)->subMinutes(($i * 37) % 1440)->getTimestamp());
        }
        $p->save();

        foreach ($d['variants'] ?? [] as $v) {
            $this->variant($p, $v, $d);
        }

        return (int) $p->getId();
    }

    private function variant(DataObject\Concrete $parent, array $v, array $d): void
    {
        $class = self::PRODUCT_CLASS;
        $obj = DataObject::getByPath($parent->getRealFullPath() . '/' . $v['sku']) ?? new $class();
        \assert($obj instanceof DataObject\Concrete);
        $obj->setType(DataObject::OBJECT_TYPE_VARIANT);
        $obj->setParent($parent);
        $obj->setKey($v['sku']);
        $obj->set('sku', $v['sku']);
        $label = implode(' / ', array_filter([$v['color'] ? ucfirst($v['color']) : null, $v['size']]));
        foreach (Tool::getValidLanguages() as $lang) {
            $obj->set('name', $d['name'] . ' – ' . $label, $lang);
        }
        $obj->set('price', $v['price']);
        $obj->set('salePrice', $v['salePrice']);
        $obj->set('colors', $v['color'] ? [$v['color']] : null);
        $obj->set('size', $v['size']);
        $obj->setPublished(true);
        $obj->save();
    }

    /** Imports a photo from demo/data once; products of the same kind share photos. */
    private function photo(string $file): Asset\Image
    {
        $path = '/Demo/Photos/' . basename($file);
        $asset = Asset::getByPath($path);
        if ($asset instanceof Asset\Image) {
            return $asset;
        }
        $asset = new Asset\Image();
        $asset->setParent(Asset\Service::createFolderByPath(\dirname($path)));
        $asset->setFilename(basename($file));
        $asset->setData((string) file_get_contents($this->dataDir . '/' . $file));
        $asset->save();

        return $asset;
    }

    private function productLayout(bool $workflow): array
    {
        return [
            'grid' => [
                'titleField' => 'name',
                'identifierField' => 'sku',
                'groups' => [
                    ['id' => 'product', 'label' => 'Product information'],
                    ['id' => 'commercial', 'label' => 'Commercial'],
                    ['id' => 'merchandising', 'label' => 'Merchandising'],
                    ['id' => 'system', 'label' => 'System'],
                ],
                'columns' => [
                    ['field' => '@completeness', 'group' => 'product', 'width' => 100, 'label' => 'Complete'],
                    ['field' => 'mainImage', 'group' => 'product', 'width' => 64, 'renderer' => 'thumbnail', 'label' => ''],
                    ['field' => 'sku', 'group' => 'product', 'width' => 140, 'renderer' => 'mono'],
                    ['field' => 'name', 'group' => 'product', 'width' => 320],
                    ['field' => 'brand', 'group' => 'product', 'width' => 140],
                    ['field' => 'price', 'group' => 'commercial', 'width' => 110],
                    ['field' => 'salePrice', 'group' => 'commercial', 'width' => 110],
                    ['field' => 'vatRate', 'group' => 'commercial', 'width' => 90],
                    ['field' => 'tags', 'group' => 'merchandising', 'width' => 220],
                    ['field' => 'colors', 'group' => 'merchandising', 'width' => 180],
                    ['field' => 'countryOfOrigin', 'group' => 'merchandising', 'width' => 150],
                    ...($workflow ? [['field' => '@workflow', 'group' => 'system', 'width' => 130]] : []),
                    ['field' => '@published', 'group' => 'system', 'width' => 130, 'renderer' => 'badge'],
                    ['field' => '@modificationDate', 'group' => 'system', 'width' => 140, 'renderer' => 'relative'],
                ],
                // catalog order: the laptops and their variants fill the first page
                'defaultSort' => ['field' => '@id', 'direction' => 'asc'],
                'pageSize' => 25,
            ],
            'filters' => [
                ['field' => 'categories', 'widget' => 'relation', 'label' => 'Category'],
                ['field' => 'brand', 'widget' => 'text', 'placeholder' => 'e.g. Vexor'],
                ['field' => 'tags', 'widget' => 'multiselect'],
                ['field' => 'price', 'widget' => 'range'],
                ...($workflow ? [['field' => '@workflow', 'widget' => 'multiselect']] : []),
                ['field' => '@published', 'widget' => 'boolean'],
                ['field' => 'colors', 'widget' => 'multiselect', 'more' => true],
                ['field' => 'salePrice', 'widget' => 'range', 'more' => true],
                ['field' => 'countryOfOrigin', 'widget' => 'multiselect', 'more' => true],
                ['field' => 'mainImage', 'widget' => 'presence', 'label' => 'Has main image', 'more' => true],
                ['field' => 'launchDate', 'widget' => 'daterange', 'more' => true],
                ['field' => 'sku', 'widget' => 'text', 'more' => true],
            ],
            'search' => ['fields' => ['sku', 'ean', 'mpn', 'name', 'brand', '@key']],
        ];
    }
}
