<?php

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

namespace App;

use Catlyn\Bundle\AdminBundle\CatlynAdminBundle;
use Catlyn\Bundle\QuillBundle\CatlynQuillBundle;
use Catlyn\HttpKernel\BundleCollection\BundleCollection;
use Catlyn\Kernel as CatlynKernel;

class Kernel extends CatlynKernel
{
    /**
     * Adds bundles to register to the bundle collection. The collection is able
     * to handle priorities and environment specific bundles.
     *
     */
    public function registerBundlesToCollection(BundleCollection $collection): void
    {
        if (class_exists(CatlynAdminBundle::class)) {
            $collection->addBundle(new CatlynAdminBundle(), 60);
        }
        if (class_exists(CatlynQuillBundle::class)) {
            $collection->addBundle(new CatlynQuillBundle());
        }
    }
}
