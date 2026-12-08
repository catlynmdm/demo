<?php

declare(strict_types=1);

namespace App\Command;

use App\Catalog\ProductClassExtender;
use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\Version;
use Catlyn\Tool;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Imports real products from Open Icecat (https://icecat.biz) into this installation.
 *
 * Starts from the seed products and follows their related products and accessories until the
 * limit is reached. Nothing from Icecat is stored in this repository: each installation fetches the
 * data itself, with its own Open Icecat account (free, register at https://icecat.biz), under the
 * Open Icecat licence: https://iceclog.com/open-content-license-opl/
 */
#[AsCommand(name: 'app:icecat:import', description: 'Import products with photos and specifications from Open Icecat')]
final class IcecatImportCommand extends Command
{
    private const API = 'https://live.icecat.biz/api';
    private const PRODUCT_CLASS = '\\Catlyn\\Model\\DataObject\\Product';
    private const CATEGORY_CLASS = '\\Catlyn\\Model\\DataObject\\Category';
    private const NOTICE = 'Product data and images: Open Icecat (icecat.biz), provided "as is" under the Open Icecat licence.';

    /**
     * The workplace catalogue the demo starts from: GTIN, with brand and part number as the
     * fallback. These are always imported; related products and accessories fill up the rest.
     */
    private const SEEDS = [
        '0198153322619|lenovo:21MC0010GE',      // ThinkPad T14 Gen 5
        '0197530076763|lenovo:21KC0024GE',      // ThinkPad X1 Carbon Gen 12
        '0198415270689|hp:9G0R7ET',             // EliteBook 840 G11
        '0198415872272|hp:A36WYET',             // EliteBook 840 G11, 32 GB
        '5397184827987|dell:WR6KH',             // Latitude 5450
        '0198415163479|hp:622Y1ET',             // Elite Mini 800 G9
        '0198153560677|lenovo:12TD000FMZ',      // ThinkCentre M70q Gen 5
        '5397184635629|dell:DELL-WD22TB4',      // Thunderbolt Dock WD22TB4
        '0193905208630|hp:5TW10AA',             // USB-C Dock G5
        '0195348192095|lenovo:40AY0090EU',      // ThinkPad Universal USB-C Dock
        '0195348677325|lenovo:40B00135EU',      // ThinkPad Universal Thunderbolt 4 Dock
        '0194721888303|hp:9SR37AA',             // Wired Desktop 320K Keyboard
        '0195713015523|lenovo:4Y51C68693',      // Essential USB Mouse
        '5706991022803|jabra:26599-999-999',    // Evolve2 65
        '5706991023312|jabra:28599-999-999',    // Evolve2 85
        '5706991026849|jabra:2775-109',         // Speak2 75
        '0887276638331|samsung:MZ-V9P1T0BW',    // 990 PRO 1 TB
        '8806090351679|samsung:MU-PC1T0T/WW',   // Portable SSD T7 1 TB
        '8715946686349|epson:C11CJ63402',       // EcoTank ET-2856
        '0192018046382|hp:W2030X',              // 415X toner
        '8806095299778|samsung:SM-S921BZKDEUB', // Galaxy S24
        '8806095163604|samsung:SM-X510NZAAEUB', // Galaxy Tab S9 FE
    ];

    /** Asset folders, the way a DAM sorts them */
    private const FOLDERS = [
        'image' => '/Icecat/Product images',
        'lifestyle' => '/Icecat/Lifestyle',
        'datasheet' => '/Icecat/Datasheets',
        'manual' => '/Icecat/Manuals',
        'video' => '/Icecat/Videos',
        'logo' => '/Icecat/Brand logos',
    ];

    /** Categories that are not products a shop shows on their own */
    private const SKIP_CATEGORIES = '/spare part|warranty|service|software licen|cable lock/i';

    public function __construct()
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('username', null, InputOption::VALUE_REQUIRED, 'Open Icecat user name (or set ICECAT_USERNAME)', getenv('ICECAT_USERNAME') ?: 'openIcecat-live')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Content language', 'en')
            ->addOption('seed', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Start product: brand:code, a GTIN, or id:<icecat id>', self::SEEDS)
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Number of products to import', '500')
            ->addOption('per-category', null, InputOption::VALUE_REQUIRED, 'At most this many products per Icecat category', '30')
            ->addOption('images', null, InputOption::VALUE_REQUIRED, 'At most this many photos per product', '4')
            ->addOption('seeds-only', null, InputOption::VALUE_NONE, 'Import only the seed products, not their related products')
            ->addOption('documents', null, InputOption::VALUE_REQUIRED, 'Datasheets, manuals and videos for: seeds, all or none', 'seeds')
            ->addOption('max-file-mb', null, InputOption::VALUE_REQUIRED, 'Skip documents and videos larger than this', '25');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = (string) $input->getOption('username');
        $lang = (string) $input->getOption('language');
        $limit = max(1, (int) $input->getOption('limit'));
        $perCategory = max(1, (int) $input->getOption('per-category'));
        $maxImages = max(1, (int) $input->getOption('images'));
        $documents = (string) $input->getOption('documents');
        $seedsOnly = (bool) $input->getOption('seeds-only');
        $maxBytes = max(1, (int) $input->getOption('max-file-mb')) * 1024 * 1024;

        $product = ClassDefinition::getByName('Product');
        if (!$product || !ClassDefinition::getByName('Category')) {
            $io->error('The Product and Category classes are missing.');

            return Command::FAILURE;
        }
        if ($user === 'openIcecat-live') {
            $io->note('Using Icecat\'s public test account. For your own use, register a free Open Icecat account and pass --username or set ICECAT_USERNAME.');
        }

        Version::disable();
        DataObject::setHideUnpublished(false);
        (new ProductClassExtender())->extend($product, ['tags' => ['Icecat' => 'Icecat']]);

        $root = DataObject\Service::createFolderByPath('/Icecat/Products');
        $categoryRoot = $this->category(DataObject\Service::createFolderByPath('/Categories'), 'ICECAT', 'Icecat', 'Products imported from Open Icecat', null);

        // each entry: the queries to try in turn, and whether it is a seed
        $queue = array_map(fn (string $seed) => ['tries' => $this->seedQueries($seed), 'seed' => true], (array) $input->getOption('seed'));
        $seen = [];
        $perCat = [];
        $imported = 0;
        $skipped = 0;
        $io->progressStart($limit);
        while ($queue && $imported < $limit) {
            $entry = array_shift($queue);
            $data = null;
            foreach ($entry['tries'] as $query) {
                if ($data = $this->fetch($query + ['UserName' => $user, 'Language' => $lang])) {
                    break;
                }
            }
            if (!$data) {
                ++$skipped;
                continue;
            }
            $info = $data['GeneralInfo'];
            $id = (int) $info['IcecatId'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($seedsOnly ? [] : $data['ProductRelated'] ?? [] as $related) {
                if (!isset($seen[(int) $related['IcecatID']])) {
                    $queue[] = ['tries' => [['icecat_id' => (int) $related['IcecatID']]], 'seed' => false];
                }
            }

            $categoryName = (string) ($info['Category']['Name']['Value'] ?? 'Other');
            $images = $this->imageUrls($data, $maxImages);
            if (!$images || (!$entry['seed'] && (preg_match(self::SKIP_CATEGORIES, $categoryName) || ($perCat[$categoryName] ?? 0) >= $perCategory))) {
                continue;
            }
            $perCat[$categoryName] = ($perCat[$categoryName] ?? 0) + 1;

            $brand = DataObject\Service::getValidKey((string) $info['Brand'], 'asset') ?: 'Other';
            $assets = [];
            foreach ($images as $n => [$url, $kind]) {
                if ($asset = $this->image($url, self::FOLDERS[$kind] . '/' . $brand, sprintf('%d-%d.jpg', $id, $n + 1))) {
                    $assets[] = $asset;
                }
            }
            if (!$assets) {
                continue;
            }
            if (!empty($info['BrandLogo'])) {
                $this->image((string) $info['BrandLogo'], self::FOLDERS['logo'], $brand . '.' . (pathinfo((string) parse_url((string) $info['BrandLogo'], PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg'));
            }
            $files = $documents === 'all' || ($documents === 'seeds' && $entry['seed']) ? $this->files($data, $brand, $id, $maxBytes) : [];

            $category = $this->category($categoryRoot, 'ICECAT-' . ($info['Category']['CategoryID'] ?? '0'), $categoryName, null, $assets[0]);
            $this->product($root, $data, $category, $assets, $files, $lang);
            ++$imported;
            $io->progressAdvance();
            usleep(150_000); // be gentle with the API
        }
        $io->progressFinish();

        $io->success(sprintf('Imported %d products in %d categories from Open Icecat%s.', $imported, count($perCat), $skipped ? sprintf(' (%d not available)', $skipped) : ''));
        $io->writeln(self::NOTICE);

        return Command::SUCCESS;
    }

    /**
     * A seed is one or more ways to find a product, separated by "|": a GTIN, brand:code or
     * id:<icecat id>.
     *
     * @return list<array<string, string|int>>
     */
    private function seedQueries(string $seed): array
    {
        $queries = [];
        foreach (explode('|', $seed) as $part) {
            $part = trim($part);
            if (str_starts_with($part, 'id:')) {
                $queries[] = ['icecat_id' => (int) substr($part, 3)];
            } elseif (ctype_digit($part)) {
                $queries[] = ['GTIN' => $part];
            } elseif ($part !== '') {
                [$brand, $code] = explode(':', $part, 2) + [1 => ''];
                $queries[] = ['Brand' => $brand, 'ProductCode' => $code];
            }
        }

        return $queries;
    }

    /** The product's data, or null when Icecat has no open content for it. */
    private function fetch(array $query): ?array
    {
        $body = @file_get_contents(self::API . '?' . http_build_query($query), false, stream_context_create([
            'http' => ['timeout' => 30, 'ignore_errors' => true, 'header' => "Accept: application/json\r\nUser-Agent: Catlyn demo importer\r\n"],
        ]));
        $json = $body ? json_decode($body, true) : null;

        return isset($json['data']['GeneralInfo']['IcecatId']) ? $json['data'] : null;
    }

    /**
     * Photos, the main one first: product shots, then pictures Icecat marks as anything else
     * (in use, lifestyle).
     *
     * @return list<array{string, string}> url and folder kind
     */
    private function imageUrls(array $data, int $max): array
    {
        $urls = [];
        if (!empty($data['Image']['HighPic'])) {
            $urls[$data['Image']['HighPic']] = 'image';
        }
        foreach ($data['Gallery'] ?? [] as $picture) {
            $url = $picture['Pic'] ?? $picture['Pic500x500'] ?? null;
            if ($url && !isset($urls[$url])) {
                $urls[$url] = ($picture['Type'] ?? 'ProductImage') === 'ProductImage' ? 'image' : 'lifestyle';
            }
        }
        $out = [];
        foreach ($urls as $url => $kind) {
            $out[] = [(string) $url, $kind];
        }

        return \array_slice($out, 0, $max);
    }

    /**
     * Datasheets, manuals and videos from Icecat's multimedia: at most a few of each, none
     * larger than $maxBytes.
     *
     * @return list<Asset>
     */
    private function files(array $data, string $brand, int $id, int $maxBytes): array
    {
        $want = ['datasheet' => 3, 'manual' => 1, 'video' => 1];
        $out = [];
        foreach ($data['Multimedia'] ?? [] as $m) {
            $type = strtolower((string) ($m['ContentType'] ?? ''));
            $kind = match (true) {
                $type === 'application/pdf' && str_contains(strtolower((string) ($m['Type'] ?? '')), 'manual') => 'manual',
                $type === 'application/pdf' => 'datasheet',
                $type === 'video/mp4' => 'video',
                default => null,
            };
            $url = (string) ($m['URL'] ?? '');
            if (!$kind || $url === '' || $want[$kind] === 0 || (int) ($m['Size'] ?? 0) > $maxBytes) {
                continue;
            }
            $title = substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($m['Description'] ?? ''))), '-'), 0, 60) ?: $kind;
            $filename = sprintf('%d-%s.%s', $id, $title, $kind === 'video' ? 'mp4' : 'pdf');
            if ($asset = $this->download($url, self::FOLDERS[$kind] . '/' . $brand, $filename, $maxBytes)) {
                $out[] = $asset;
                --$want[$kind];
            }
        }

        return $out;
    }

    private function download(string $url, string $folder, string $filename, int $maxBytes): ?Asset
    {
        $asset = Asset::getByPath($folder . '/' . $filename);
        if ($asset) {
            return $asset;
        }
        $bytes = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 120, 'header' => "User-Agent: Catlyn demo importer\r\n"]]), 0, $maxBytes + 1);
        if (!$bytes || \strlen($bytes) > $maxBytes) {
            return null;
        }
        $asset = Asset::create(Asset\Service::createFolderByPath($folder)->getId(), ['filename' => $filename, 'data' => $bytes], false);
        $asset->save();

        return $asset;
    }

    private function image(string $url, string $folder, string $filename): ?Asset\Image
    {
        $asset = Asset::getByPath($folder . '/' . $filename);
        if ($asset instanceof Asset\Image) {
            return $asset;
        }
        $bytes = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 60, 'header' => "User-Agent: Catlyn demo importer\r\n"]]));
        if (!$bytes || @getimagesizefromstring($bytes) === false) {
            return null;
        }
        $asset = new Asset\Image();
        $asset->setParent(Asset\Service::createFolderByPath($folder));
        $asset->setFilename($filename);
        $asset->setData($bytes);
        $asset->save();

        return $asset;
    }

    private function category(DataObject\AbstractObject $parent, string $code, string $name, ?string $description, ?Asset\Image $image): DataObject\Concrete
    {
        $key = DataObject\Service::getValidKey($name, 'object');
        $class = self::CATEGORY_CLASS;
        $obj = DataObject::getByPath($parent->getRealFullPath() . '/' . $key);
        if ($obj instanceof DataObject\Concrete) {
            return $obj;
        }
        $obj = new $class();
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

    /**
     * @param list<Asset\Image> $images
     * @param list<Asset>       $files
     */
    private function product(DataObject\Folder $folder, array $data, DataObject\Concrete $category, array $images, array $files, string $lang): void
    {
        $info = $data['GeneralInfo'];
        $sku = 'IC-' . $info['IcecatId'];
        $class = self::PRODUCT_CLASS;
        $p = DataObject::getByPath($folder->getRealFullPath() . '/' . $sku) ?? new $class();
        \assert($p instanceof DataObject\Concrete);

        $summary = $info['SummaryDescription']['LongSummaryDescription'] ?? $info['SummaryDescription']['ShortSummaryDescription'] ?? '';
        $description = trim((string) ($info['Description']['LongDesc'] ?? ''));
        $html = ($description !== '' ? $description : '<p>' . htmlspecialchars($summary) . '</p>')
            . $this->specifications($data['FeaturesGroups'] ?? [])
            . '<p><small>' . htmlspecialchars(self::NOTICE) . '</small></p>';

        $p->setParent($folder);
        $p->setKey($sku);
        $p->set('sku', $sku);
        $p->set('ean', $info['GTIN'][0] ?? null);
        $p->set('mpn', $info['BrandPartCode'] ?? null);
        foreach (Tool::getValidLanguages() as $language) {
            $local = $language === $lang;
            $p->set('name', $info['Title'], $language);
            $p->set('shortDescription', $local ? ($info['SummaryDescription']['ShortSummaryDescription'] ?? null) : null, $language);
            $p->set('description', $local ? $html : null, $language);
        }
        $p->set('brand', $info['Brand']);
        $p->set('manufacturer', $info['Brand']);
        $p->set('productType', 'single');
        if ($date = \DateTime::createFromFormat('d-m-Y', (string) ($info['ReleaseDate'] ?? ''))) {
            $p->set('launchDate', \Carbon\Carbon::instance($date)->startOfDay());
        }
        $p->set('mainImage', $images[0]);
        $p->set('gallery', new DataObject\Data\ImageGallery(array_map(fn ($img) => new DataObject\Data\Hotspotimage($img), \array_slice($images, 1))));
        $p->set('categories', [$category]);
        if ($files) {
            $p->set('documents', $files);
        }
        $p->set('tags', ['Icecat']);
        $p->setPublished(true);
        $p->save();
    }

    /** The Icecat specifications as an HTML table per feature group. */
    private function specifications(array $groups): string
    {
        $html = '';
        foreach ($groups as $group) {
            $rows = '';
            foreach ($group['Features'] ?? [] as $feature) {
                $name = $feature['Feature']['Name']['Value'] ?? null;
                $value = $feature['PresentationValue'] ?? $feature['Value'] ?? null;
                if ($name !== null && $value !== null && $value !== '') {
                    $rows .= '<tr><th>' . htmlspecialchars((string) $name) . '</th><td>' . htmlspecialchars((string) $value) . '</td></tr>';
                }
            }
            if ($rows !== '') {
                $html .= '<h3>' . htmlspecialchars((string) ($group['FeatureGroup']['Name']['Value'] ?? '')) . '</h3><table>' . $rows . '</table>';
            }
        }

        return $html;
    }
}
