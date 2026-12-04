<?php
/***************************************************************
 *  Copyright notice
 *
 *  (c) 2025 Dirk Wenzel <wenzel@cps-it.de>
 *  All rights reserved
 *
 * The GNU General Public License can be found at
 * http://www.gnu.org/copyleft/gpl.html.
 * A copy is found in the text file GPL.txt and important notices to the license
 * from the author is found in LICENSE.txt distributed with these scripts.
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use Composer\InstalledVersions;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $containerConfigurator): void {
    $corePath = InstalledVersions::getInstallPath('cpsit/import-export-core');
    // Schema/: validating component configurations needs opis/json-schema,
    // which the extension does not require; without the service, the
    // component factory of the core validates no configurations.
    $containerConfigurator->services()->load(
        'CPSIT\\ImportExportCore\\',
        $corePath . '/Classes/*',
    )->exclude([
        $corePath . '/Classes/Schema',
    ]);
};
