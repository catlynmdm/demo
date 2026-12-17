<?php

declare(strict_types=1);

namespace App\Command;

use Catlyn\Model\Translation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;

/**
 * Writes the German, French and Italian names of the demo data model (translations/admin.*.yaml)
 * into the admin translations, where the classic admin and the workspace read them. An entry
 * someone has translated already is kept; only empty ones and ones that just repeat the key change.
 */
#[AsCommand(name: 'app:demo:translations', description: 'Translate the demo data model (classes, fields, options) into German, French and Italian')]
final class DemoTranslationsCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $files = glob(CATLYN_PROJECT_ROOT . '/translations/admin.*.yaml') ?: [];
        $byKey = [];
        foreach ($files as $file) {
            $language = basename($file, '.yaml');
            $language = substr($language, strlen('admin.'));
            foreach ((array) Yaml::parseFile($file) as $key => $text) {
                $byKey[(string) $key][$language] = (string) $text;
            }
        }

        $changed = 0;
        foreach ($byKey as $key => $texts) {
            $translation = Translation::getByKey($key, Translation::DOMAIN_ADMIN, true);
            $dirty = false;
            foreach ($texts as $language => $text) {
                $current = trim((string) $translation->getTranslation($language));
                if ($current === '' || $current === $key) {
                    $translation->addTranslation($language, $text);
                    $dirty = true;
                }
            }
            if ($dirty) {
                $translation->save();
                $changed++;
            }
        }
        Translation::clearDependentCache();
        $io->writeln(sprintf('Admin translations: <info>%d</info> of %d names updated', $changed, count($byKey)));

        return Command::SUCCESS;
    }
}
