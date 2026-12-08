<?php

declare(strict_types=1);

namespace App\Command;

use Catlyn\Model\Asset;
use Catlyn\Model\DataObject;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\ClassDefinition\CustomLayout;
use Catlyn\Model\DataObject\ClassDefinition\Data;
use Catlyn\Model\DataObject\ClassDefinition\Layout;
use Catlyn\Model\User;
use Catlyn\Tool\Authentication;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sets up the demo's team: custom layouts of the Product class for each job, roles with their
 * permissions, folders, languages and layouts, and one user per role. Safe to run again: what
 * exists is updated, nothing is duplicated.
 */
#[AsCommand(name: 'app:demo:roles', description: 'Create demo roles, users and custom layouts for the Product class')]
final class DemoRolesCommand extends Command
{
    private const CATEGORIES = '/Categories';
    /** where the products and their pictures live: app:demo:install's folders by default */
    private string $products = '/Products';

    private string $assets = '/Demo';

    /**
     * Custom layouts: panel => fields that stay editable (true = all of them). Panels not listed
     * are left out; fields not listed are shown read-only. "only" cuts a panel down to some fields,
     * "hide" drops fields wherever they are. The main image stays in every layout: the page header
     * shows it.
     */
    private const LAYOUTS = [
        'product_content' => [
            'name' => 'Content',
            'description' => 'Names, descriptions, images and categories. Prices and logistics are hidden.',
            'panels' => ['general' => true, 'identification' => [], 'descriptions' => true, 'images' => true, 'categories' => true],
        ],
        'product_pricing' => [
            'name' => 'Pricing',
            'description' => 'Prices and VAT, with the product facts to recognise it.',
            'panels' => ['identification' => [], 'general' => [], 'pricing' => true, 'images' => []],
            'only' => ['images' => ['mainImage']],
        ],
        'product_translation' => [
            'name' => 'Translation',
            'description' => 'The texts to translate: name and descriptions.',
            'panels' => ['identification' => [], 'general' => ['name'], 'descriptions' => true, 'images' => []],
            'only' => ['general' => ['name'], 'images' => ['mainImage']],
        ],
        'product_logistics' => [
            'name' => 'Logistics',
            'description' => 'Colours, weight, availability and size.',
            'panels' => ['identification' => [], 'general' => [], 'logistics' => true, 'images' => []],
            'only' => ['images' => ['mainImage']],
        ],
        'product_sales' => [
            'name' => 'Sales overview',
            'description' => 'Everything a sales team quotes from, read-only. Purchase cost is hidden.',
            'panels' => ['general' => [], 'identification' => [], 'descriptions' => [], 'pricing' => [], 'images' => [], 'categories' => []],
            'hide' => ['cost'],
        ],
    ];

    private const ALL_RIGHTS = ['list' => true, 'view' => true, 'save' => true, 'publish' => true, 'unpublish' => true, 'delete' => true, 'rename' => true, 'create' => true, 'settings' => true, 'versions' => true, 'properties' => true];
    private const EDIT = ['list' => true, 'view' => true, 'save' => true, 'versions' => true];
    private const READ = ['list' => true, 'view' => true];

    /**
     * Roles: permissions, then object and asset workspaces (path => rights, languages, layouts).
     * Languages: null = all; layouts: null = the main layout.
     */
    private function roles(): array
    {
        return [
            'product-manager' => [
                'permissions' => ['objects', 'assets', 'catlyn_workspace_access', 'catlyn_workspace_bulk_edit', 'catlyn_workspace_export', 'catlyn_workspace_reports', 'catlyn_workspace_manage_reports', 'catlyn_workspace_manage_shared_views', 'notes_events', 'workflow_details'],
                'objects' => [$this->products => [self::ALL_RIGHTS, null, null, null], self::CATEGORIES => [self::ALL_RIGHTS, null, null, null]],
                'assets' => [$this->assets => self::ALL_RIGHTS],
            ],
            'marketing-editor' => [
                'permissions' => ['objects', 'assets', 'catlyn_workspace_access', 'catlyn_workspace_bulk_edit', 'catlyn_workspace_reports'],
                'objects' => [$this->products => [self::EDIT + ['create' => true], null, null, ['product_content']], self::CATEGORIES => [self::READ, null, null, null]],
                'assets' => [$this->assets => self::EDIT + ['publish' => true, 'create' => true, 'rename' => true]], // assets save with "publish"
            ],
            'pricing-manager' => [
                'permissions' => ['objects', 'assets', 'catlyn_workspace_access', 'catlyn_workspace_bulk_edit', 'catlyn_workspace_export', 'catlyn_workspace_reports'],
                'objects' => [$this->products => [self::EDIT + ['publish' => true], null, 'en', ['product_pricing']], self::CATEGORIES => [self::READ, null, null, null]],
                'assets' => [$this->assets => self::READ],
            ],
            'translator' => [
                'permissions' => ['objects', 'assets', 'catlyn_workspace_access'],
                'objects' => [$this->products => [self::EDIT, 'en,de,fr', 'de,fr', ['product_translation']]],
                'assets' => [$this->assets => self::READ],
            ],
            'logistics-coordinator' => [
                'permissions' => ['objects', 'assets', 'catlyn_workspace_access', 'catlyn_workspace_export', 'catlyn_workspace_reports'],
                'objects' => [$this->products => [self::EDIT, null, 'en', ['product_logistics']]],
                'assets' => [$this->assets => self::READ],
            ],
            'sales' => [
                'permissions' => ['objects', 'assets', 'catlyn_workspace_access', 'catlyn_workspace_export', 'catlyn_workspace_reports'],
                'objects' => [$this->products => [self::READ, null, '', ['product_sales']], self::CATEGORIES => [self::READ, null, null, null]],
                'assets' => [$this->assets => self::READ],
            ],
        ];
    }

    /** user name => [first name, last name, role, UI language]; role names allow no spaces */
    private const USERS = [
        'pm.mueller' => ['Anna', 'Müller', 'product-manager', 'de'],
        'content.schmidt' => ['Jonas', 'Schmidt', 'marketing-editor', 'en'],
        'pricing.weber' => ['Lena', 'Weber', 'pricing-manager', 'de'],
        'translator.dubois' => ['Claire', 'Dubois', 'translator', 'en'],
        'logistics.fischer' => ['Paul', 'Fischer', 'logistics-coordinator', 'de'],
        'sales.meier' => ['Tom', 'Meier', 'sales', 'en'],
    ];

    protected function configure(): void
    {
        $this->addOption('password', null, InputOption::VALUE_REQUIRED, 'Password for the demo users', 'Catlyn-Demo-2026!');
        $this->addOption('products', null, InputOption::VALUE_REQUIRED, 'Folder of the products (/Icecat/Products after app:icecat:import)', '/Products');
        $this->addOption('assets', null, InputOption::VALUE_REQUIRED, 'Folder of the product pictures (/Icecat after app:icecat:import)', '/Demo');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->products = (string) $input->getOption('products');
        $this->assets = (string) $input->getOption('assets');
        $class = ClassDefinition::getByName('Product');
        if (!$class) {
            $io->error('The Product class is missing.');

            return Command::FAILURE;
        }

        if ($this->qualityColumn($class)) {
            $io->writeln('Product list: added the <info>Data quality</info> column');
        }

        foreach (self::LAYOUTS as $id => $spec) {
            $this->layout($class, $id, $spec);
            $io->writeln(sprintf('Layout <info>%s</info> (%s)', $spec['name'], $id));
        }

        $roleIds = [];
        foreach ($this->roles() as $name => $spec) {
            $roleIds[$name] = $this->role($class, $name, $spec)->getId();
            $io->writeln(sprintf('Role <info>%s</info>', $name));
        }

        $password = (string) $input->getOption('password');
        $rows = [];
        foreach (self::USERS as $login => [$first, $last, $role, $language]) {
            $this->user($login, $first, $last, $roleIds[$role], $language, $password);
            $rows[] = [$login, "$first $last", $role];
        }
        $io->table(['User', 'Name', 'Role'], $rows);
        $io->writeln(sprintf('Password for all of them: %s', $password));

        return Command::SUCCESS;
    }

    /**
     * Shows each product's completeness score in the workspace's product list, after the brand.
     * False when the column is there already or the workspace has no list settings yet.
     */
    private function qualityColumn(ClassDefinition $class): bool
    {
        $db = \Catlyn\Db::get();
        $json = $db->fetchOne('SELECT config FROM catlyn_workspace_class_config WHERE class_id = ?', [$class->getId()]);
        $config = $json ? json_decode((string) $json, true) : null;
        if (!\is_array($config['grid']['columns'] ?? null) || \in_array('@completeness', array_column($config['grid']['columns'], 'field'), true)) {
            return false;
        }
        $at = array_search('brand', array_column($config['grid']['columns'], 'field'), true);
        $column = ['field' => '@completeness', 'group' => 'product', 'width' => 120, 'label' => 'Data quality'];
        array_splice($config['grid']['columns'], $at === false ? 2 : $at + 1, 0, [$column]);
        $db->update('catlyn_workspace_class_config', ['config' => json_encode($config, JSON_UNESCAPED_UNICODE), 'modification_date' => time()], ['class_id' => $class->getId()]);

        return true;
    }

    private function layout(ClassDefinition $class, string $id, array $spec): void
    {
        $main = unserialize(serialize($class->getLayoutDefinitions())); // a copy to cut down
        $tabs = new Layout\Tabpanel();
        $tabs->setName('tabs');
        foreach ($spec['panels'] as $panelName => $editable) {
            $panel = $this->find($main, $panelName);
            if (!$panel instanceof Layout\Panel) {
                continue;
            }
            if (isset($spec['only'][$panelName])) {
                $this->keepOnly($panel, $spec['only'][$panelName]);
            }
            $this->hide($panel, $spec['hide'] ?? []);
            $this->editable($panel, $editable);
            $tabs->addChild($panel);
        }
        $root = new Layout\Panel();
        $root->setName('catlyn_root');
        $root->addChild($tabs);

        $layout = CustomLayout::getById($id) ?? new CustomLayout();
        $layout->setId($id);
        $layout->setName($spec['name']);
        $layout->setDescription($spec['description']);
        $layout->setClassId($class->getId());
        $layout->setLayoutDefinitions($root);
        $layout->setDefault(false);
        $layout->save();
    }

    private function find(Layout $node, string $name): ?Layout
    {
        foreach ($node->getChildren() as $child) {
            if ($child instanceof Layout && $child->getName() === $name) {
                return $child;
            }
            if ($child instanceof Layout && ($found = $this->find($child, $name))) {
                return $found;
            }
        }

        return null;
    }

    /** @param list<string> $fields */
    private function keepOnly(Layout $panel, array $fields): void
    {
        $panel->setChildren(array_values(array_filter($panel->getChildren(), function ($child) use ($fields) {
            if ($child instanceof Data\Localizedfields) {
                $child->setChildren(array_values(array_filter($child->getChildren(), fn ($c) => \in_array($c->getName(), $fields, true))));

                return \count($child->getChildren()) > 0;
            }

            return \in_array($child->getName(), $fields, true);
        })));
    }

    /** @param list<string> $fields */
    private function hide(Layout|Data\Localizedfields $node, array $fields): void
    {
        $node->setChildren(array_values(array_filter($node->getChildren(), fn ($c) => !\in_array($c->getName(), $fields, true))));
        foreach ($node->getChildren() as $child) {
            if ($child instanceof Layout || $child instanceof Data\Localizedfields) {
                $this->hide($child, $fields);
            }
        }
    }

    /** @param true|list<string> $editable true: all fields; a list: only those */
    private function editable(Layout|Data\Localizedfields $node, bool|array $editable): void
    {
        foreach ($node->getChildren() as $child) {
            if ($child instanceof Layout || $child instanceof Data\Localizedfields) {
                $this->editable($child, $editable);
            } elseif ($child instanceof Data) {
                $child->setNoteditable(!($editable === true || \in_array($child->getName(), $editable, true)));
            }
        }
    }

    private function role(ClassDefinition $class, string $name, array $spec): User\Role
    {
        $role = User\Role::getByName($name) ?? new User\Role();
        $role->setName($name);
        $role->setParentId(0);
        $role->setPermissions($spec['permissions']);

        $objects = [];
        foreach ($spec['objects'] as $path => [$rights, $view, $edit, $layouts]) {
            $element = DataObject::getByPath($path);
            if (!$element) {
                continue;
            }
            $ws = new User\Workspace\DataObject();
            $ws->setValues($rights + ['cid' => $element->getId(), 'cpath' => $element->getRealFullPath()]);
            $ws->setLView($view);
            $ws->setLEdit($edit);
            $ws->setLayouts($layouts ? implode(',', array_map(fn ($l) => $class->getId() . '_' . $l, $layouts)) : null);
            $objects[] = $ws;
        }
        $role->setWorkspacesObject($objects);

        $assets = [];
        foreach ($spec['assets'] as $path => $rights) {
            $element = Asset::getByPath($path);
            if (!$element) {
                continue;
            }
            $ws = new User\Workspace\Asset();
            $ws->setValues($rights + ['cid' => $element->getId(), 'cpath' => $element->getRealFullPath()]);
            $assets[] = $ws;
        }
        $role->setWorkspacesAsset($assets);
        $role->save();

        return $role;
    }

    private function user(string $login, string $first, string $last, int $roleId, string $language, string $password): void
    {
        $user = User::getByName($login) ?? new User();
        $user->setName($login);
        $user->setParentId(0);
        $user->setFirstname($first);
        $user->setLastname($last);
        $user->setEmail($login . '@example.com');
        $user->setLanguage($language);
        $user->setActive(true);
        $user->setAdmin(false);
        $user->setRoles([$roleId]);
        $user->setPassword(Authentication::getPasswordHash($login, $password));
        $user->save();
    }
}
