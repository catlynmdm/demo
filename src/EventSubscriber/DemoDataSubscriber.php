<?php

declare(strict_types=1);

/**
 * Catlyn
 *
 * This source file is licensed under the GNU General Public License version 3 (GPLv3).
 *
 * Full copyright and license information is available in
 * LICENSE.md and NOTICE.md which are distributed with this source code.
 *
 * @copyright  Copyright (c) Catlyn contributors and the original authors (see NOTICE.md)
 * @license    https://www.gnu.org/licenses/gpl-3.0.html  GNU General Public License version 3 (GPLv3)
 */

namespace App\EventSubscriber;

use Catlyn\Bundle\InstallBundle\Event\InstallerStepEvent;
use Catlyn\Bundle\InstallBundle\Event\InstallEvents;
use Catlyn\Tool\Console;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Process\Process;

/**
 * Installs the workspace, loads the demo store and adds its demo users once catlyn-install is done, so the demo
 * installs with one command like the skeleton does. Each step runs as its own process: the
 * installer's kernel is not the application's.
 */
class DemoDataSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [InstallEvents::EVENT_NAME_STEP => 'onStep'];
    }

    public function onStep(InstallerStepEvent $event): void
    {
        if ($event->getType() !== 'complete') {
            return;
        }

        // the workspace first: the demo store writes its list and filter setup there;
        // then the roles and users that show what each team sees
        foreach ([['catlyn:bundle:install', 'CatlynWorkspaceBundle'], ['app:demo:install'], ['app:demo:roles']] as $command) {
            $process = new Process([Console::getPhpCli(), CATLYN_PROJECT_ROOT . '/bin/console', ...$command, '--no-interaction']);
            $process->setTimeout(null);
            $process->run(static fn (string $type, string $out) => print $out);
            if (!$process->isSuccessful()) {
                throw new \RuntimeException(sprintf('"bin/console %s" failed. Run it again to finish the demo.', implode(' ', $command)));
            }
        }
    }
}
