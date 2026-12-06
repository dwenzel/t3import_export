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
use CPSIT\ImportExportCore\DependencyInjection\ComponentPass;
use CPSIT\ImportExportCore\DependencyInjection\CoreComponentTagPass;
use CPSIT\ImportExportCore\DependencyInjection\CoreServices;
use CPSIT\ImportExportCore\File\DataTargetCSV;
use CPSIT\ImportExportCore\Messaging\MessageContainer;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Services of cpsit/import-export-core, which is not a TYPO3 extension.
 *
 * Components are registered in the ComponentRegistry of the core by their
 * identifiers (`#[AsComponent]`, e.g. `processor.set-values@1`) while the
 * container is built: the attribute is mapped to the tag of the core for
 * autoconfigured services, CoreComponentTagPass tags the components of the
 * core, ComponentPass registers the tagged classes.
 *
 * The services of the extension are defined in Services.yaml, which TYPO3
 * loads after this file. Definitions of core components there would replace
 * those below; define them here.
 */
return static function (ContainerConfigurator $containerConfigurator, ContainerBuilder $containerBuilder): void {
    ComponentPass::registerAttributeForAutoconfiguration($containerBuilder);
    $containerBuilder->addCompilerPass(
        new CoreComponentTagPass(),
        PassConfig::TYPE_BEFORE_OPTIMIZATION,
        CoreComponentTagPass::PRIORITY
    );
    $containerBuilder->addCompilerPass(new ComponentPass());

    $corePath = InstalledVersions::getInstallPath('cpsit/import-export-core');
    $services = $containerConfigurator->services();
    // Not public: many classes of the core are no services (value objects,
    // messages); private definitions that nothing uses are removed.
    $services->defaults()
        ->autowire()
        ->autoconfigure();
    // Not services: Attribute/, DependencyInjection/ (CoreServices defines
    // services of its own and is not used), Exception/.
    // Schema/: validating component configurations needs opis/json-schema,
    // which the extension does not require; without a validator service, the
    // component factory of the core validates no configurations. The schema
    // registry is defined below.
    $services->load(
        'CPSIT\\ImportExportCore\\',
        $corePath . '/Classes/*',
    )->exclude([
        $corePath . '/Classes/Attribute',
        $corePath . '/Classes/DependencyInjection',
        $corePath . '/Classes/Exception',
        $corePath . '/Classes/Schema',
    ]);

    // Components of the core are public, for Typo3Instantiator, and not
    // shared, as with CoreServices: each task gets its own instance.
    foreach (CoreServices::COMPONENTS as $className) {
        $services->get($className)->public()->share(false);
    }

    // JSON schemas of the components: those of the core and of the extension
    // (Resources/Private/Schema). The registry does not need
    // opis/json-schema. The validator, which does, is created by the command
    // t3import-export:config:validate; it is not defined as a service, so the
    // component factory does not validate configurations when tasks are
    // created (opt-in in the core). See Documentation/Schemas.rst
    $services->set(ComponentSchemaRegistry::class)
        ->public()
        ->call('addDirectory', [dirname(__DIR__) . '/Resources/Private/Schema']);

    // Not shared: each component that gets the message container from the
    // container has its own one. Messages that a component logs must not
    // reach the components of other tasks (e.g. several tasks of the
    // scheduler in one process).
    $services->get(MessageContainer::class)->share(false);

    // Files: the resolver of the targets checks the names of written files,
    // see Services.yaml and Documentation/Persistence/Files.rst
    $services->get(DataTargetCSV::class)
        ->arg('$pathResolver', service('t3import_export.target_path_resolver'));
};
