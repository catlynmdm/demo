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

use Catlyn\Bundle\AdminBundle\CatlynAdminBundle;
use Catlyn\Bundle\InstallBundle\Event\BundleSetupEvent;
use Catlyn\Bundle\InstallBundle\Event\InstallEvents;
use Catlyn\Bundle\QuillBundle\CatlynQuillBundle;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Vezo\CatlynWorkspaceBundle\CatlynWorkspaceBundle;

class BundleSetupSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            InstallEvents::EVENT_BUNDLE_SETUP => [
                ['bundleSetup'],
            ],
        ];
    }

    public function bundleSetup(BundleSetupEvent $event): void
    {
        // add required CatlynAdminBundle
        if (class_exists(CatlynAdminBundle::class)) {
            $event->addRequiredBundle(
                'CatlynAdminBundle',
                CatlynAdminBundle::class,
                true
            );
        }
        if (class_exists(CatlynQuillBundle::class)) {
            $event->addRequiredBundle(
                'CatlynQuillBundle',
                CatlynQuillBundle::class,
                true
            );
        }
        // the workspace UI is a separate package: installed with the project when composer brought it in
        if (class_exists(CatlynWorkspaceBundle::class)) {
            $event->addRequiredBundle('CatlynWorkspaceBundle', CatlynWorkspaceBundle::class);
        }
    }
}
