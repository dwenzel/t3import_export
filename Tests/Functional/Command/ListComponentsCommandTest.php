<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Command;

use CPSIT\ImportExportCore\Dbal\DataSourceDBAL;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRole;
use CPSIT\T3importExport\Command\ListComponentsCommand;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataTargetRepository;
use CPSIT\T3importExport\Tests\Functional\Fixtures\Classes\DeprecatedIdentifierFinisher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The command t3import-export:components lists the components of the
 * registry of the TYPO3 container.
 */
#[CoversClass(ListComponentsCommand::class)]
class ListComponentsCommandTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    private function createTester(): CommandTester
    {
        return new CommandTester($this->get(CommandRegistry::class)->getCommandByIdentifier(ListComponentsCommand::DEFAULT_NAME));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function executeJson(array $input = []): array
    {
        $tester = $this->createTester();
        self::assertSame(Command::SUCCESS, $tester->execute($input + ['--format' => 'json']));
        $rows = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($rows);

        return $rows;
    }

    #[Test]
    public function commandIsRegistered(): void
    {
        self::assertInstanceOf(
            ListComponentsCommand::class,
            $this->get(CommandRegistry::class)->getCommandByIdentifier('t3import-export:components')
        );
    }

    #[Test]
    public function tableListsIdentifiersWithRoleTaskKeyAndClass(): void
    {
        $tester = $this->createTester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        $display = $tester->getDisplay();
        foreach (['Role', 'Task key', 'Identifier', 'Class', 'Notes'] as $header) {
            self::assertStringContainsString($header, $display);
        }
        self::assertMatchesRegularExpression(
            '/\|\s+finisher\s+\|\s+finishers\s+\|\s+finisher\.clear-cache@1\s+\|\s+' . preg_quote(ClearCache::class, '/') . '\s+\|\s+\|/',
            $display
        );
        self::assertMatchesRegularExpression(
            '/\|\s+source\s+\|\s+source\s+\|\s+source\.database@1\s+\|\s+' . preg_quote(DataSourceDBAL::class, '/') . '\s+\|/',
            $display
        );
        // roles in the order of ComponentRole, identifiers sorted
        self::assertLessThan(strpos($display, 'source.csv@1'), strpos($display, 'initializer.delete-from-table@1'));
        self::assertLessThan(strpos($display, 'finisher.clear-cache@1'), strpos($display, 'target.database@1'));
        self::assertLessThan(strpos($display, 'source.database@1'), strpos($display, 'source.csv@1'));
    }

    #[Test]
    public function defaultsOfSourceAndTargetAreMarked(): void
    {
        $rows = $this->executeJson(['--role' => ['source', 'target']]);

        $defaults = array_values(array_filter($rows, static fn(array $row): bool => $row['default'] === true));
        self::assertSame(
            [
                ['source', 'DataSourceDB', DataSourceDB::class, true],
                ['target', 'target.extbase-repository@1', DataTargetRepository::class, false],
            ],
            array_map(static fn(array $row): array => [$row['role'], $row['name'], $row['class'], $row['shortName']], $defaults)
        );

        $tester = $this->createTester();
        $tester->execute(['--role' => ['source']]);
        self::assertMatchesRegularExpression(
            '/\|\s+source\s+\|\s+source\s+\|\s+DataSourceDB\s+\|\s+' . preg_quote(DataSourceDB::class, '/') . '\s+\|\s+default; short name\s+\|/',
            $tester->getDisplay()
        );
    }

    #[Test]
    public function roleOptionAcceptsPrefixAndTaskKey(): void
    {
        $byPrefix = $this->executeJson(['--role' => ['processor']]);
        $byTaskKey = $this->executeJson(['--role' => ['preProcessors']]);

        self::assertSame($byPrefix, $byTaskKey);
        self::assertNotSame([], $byPrefix);
        self::assertSame(['processor'], array_values(array_unique(array_column($byPrefix, 'role'))));
        self::assertContains('processor.lookup-db@1', array_column($byPrefix, 'name'));
        self::assertContains('processor.set-values@1', array_column($byPrefix, 'name'));
    }

    #[Test]
    public function jsonListsAllRegisteredNames(): void
    {
        $rows = $this->executeJson();
        $registry = $this->get(ComponentRegistry::class);

        $expected = [];
        foreach (ComponentRole::cases() as $role) {
            foreach ($registry->getRegistered($role->interface()) as $name => $className) {
                $expected[$role->prefix() . ' ' . $name] = $className;
            }
        }
        $listed = [];
        foreach ($rows as $row) {
            self::assertSame(
                ['role', 'taskKey', 'name', 'class', 'shortName', 'deprecated', 'replacement', 'default'],
                array_keys($row)
            );
            if ($row['name'] !== null) {
                $listed[$row['role'] . ' ' . $row['name']] = $row['class'];
            }
        }
        ksort($expected);
        ksort($listed);
        self::assertSame($expected, $listed);
        self::assertGreaterThanOrEqual(46, count($listed));
    }

    #[Test]
    public function shortNamesAndDeprecatedIdentifiersAreMarked(): void
    {
        $registry = $this->get(ComponentRegistry::class);
        $registry->register(ComponentRole::Finisher->interface(), 'clearCache', ClearCache::class);
        // the fixture is no service, so its #[AsComponent] is not registered by
        // the container; the command reads the deprecation from the attribute
        $registry->register(ComponentRole::Finisher->interface(), 'finisher.test-old@1', DeprecatedIdentifierFinisher::class);

        $rows = $this->executeJson(['--role' => ['finisher']]);
        $byName = array_column($rows, null, 'name');

        self::assertTrue($byName['clearCache']['shortName']);
        self::assertFalse($byName['clearCache']['deprecated']);
        self::assertFalse($byName['finisher.test-old@1']['shortName']);
        self::assertTrue($byName['finisher.test-old@1']['deprecated']);
        self::assertSame('finisher.clear-cache@1', $byName['finisher.test-old@1']['replacement']);
        self::assertFalse($byName['finisher.clear-cache@1']['deprecated']);

        $tester = $this->createTester();
        $tester->execute(['--role' => ['finisher']]);
        $display = $tester->getDisplay();
        self::assertMatchesRegularExpression('/\|\s+clearCache\s+\|[^|]+\|\s+short name\s+\|/', $display);
        self::assertMatchesRegularExpression('/\|\s+finisher\.test-old@1\s+\|[^|]+\|\s+deprecated, use finisher\.clear-cache@1\s+\|/', $display);
    }

    /**
     * `LookUpDB` and `SetL10nParent` are deprecated in favour of the core
     * lookup (#235)
     */
    #[Test]
    public function lookupComponentsOfTheExtensionAreMarkedAsDeprecated(): void
    {
        $byName = array_column($this->executeJson(), null, 'name');

        foreach (['processor.lookup-db@1', 'post-processor.l10n-parent@1'] as $name) {
            self::assertTrue($byName[$name]['deprecated'], $name);
            self::assertSame('processor.lookup@1', $byName[$name]['replacement'], $name);
        }
        self::assertFalse($byName['processor.lookup@1']['deprecated']);

        $tester = $this->createTester();
        $tester->execute(['--role' => ['processor']]);
        self::assertMatchesRegularExpression(
            '/\|\s+processor\.lookup-db@1\s+\|[^|]+\|\s+deprecated, use processor\.lookup@1\s+\|/',
            $tester->getDisplay()
        );
    }

    #[Test]
    public function invalidRoleIsRejected(): void
    {
        $tester = $this->createTester();

        self::assertSame(
            Command::INVALID,
            $tester->execute(['--role' => ['preprocessor'], '--format' => 'json'], ['capture_stderr_separately' => true])
        );
        self::assertSame('', $tester->getDisplay());
        $error = $tester->getErrorOutput();
        self::assertStringContainsString('Invalid role "preprocessor"', $error);
        self::assertStringContainsString('initializer, source, filter, processor', $error);
        self::assertStringContainsString('initializers, source, filters, preProcessors', $error);
    }

    #[Test]
    public function invalidFormatIsRejected(): void
    {
        $tester = $this->createTester();

        self::assertSame(Command::INVALID, $tester->execute(['--format' => 'xml'], ['capture_stderr_separately' => true]));
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('Invalid format "xml"', $tester->getErrorOutput());
    }
}
