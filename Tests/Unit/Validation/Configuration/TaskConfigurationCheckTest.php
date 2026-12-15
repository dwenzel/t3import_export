<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Validation\Configuration;

use CPSIT\ImportExportCore\DependencyInjection\ContainerFactory;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Factory\ComponentRegistryInterface;
use CPSIT\ImportExportCore\Persistence\NullDataTarget;
use CPSIT\ImportExportCore\Pipeline\FinisherInterface;
use CPSIT\ImportExportCore\Pipeline\PreProcessorInterface;
use CPSIT\ImportExportCore\Processor\SetValuesPreProcessor;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedEntity;
use CPSIT\ImportExportCore\Schema\JsonSchemaConfigurationValidator;
use CPSIT\T3importExport\Component\Finisher\ClearCache;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Tests\Unit\Fixtures\LoggingPreProcessor;
use CPSIT\T3importExport\Tests\Unit\Schema\ComponentSchemaTest;
use CPSIT\T3importExport\Validation\Configuration\ComponentCheckResult;
use CPSIT\T3importExport\Validation\Configuration\TaskConfigurationCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;

#[CoversClass(TaskConfigurationCheck::class)]
#[CoversClass(ComponentCheckResult::class)]
class TaskConfigurationCheckTest extends TestCase
{
    private ComponentRegistry $registry;
    private TaskConfigurationCheck $subject;
    private JsonSchemaConfigurationValidator $validator;

    protected function setUp(): void
    {
        $registry = ContainerFactory::create()->get(ComponentRegistryInterface::class);
        self::assertInstanceOf(ComponentRegistry::class, $registry);
        $registry->register(FinisherInterface::class, 'finisher.clear-cache@1', ClearCache::class);
        $this->registry = $registry;
        $this->subject = new TaskConfigurationCheck($registry);
        $schemas = new ComponentSchemaRegistry();
        $schemas->addDirectory(ComponentSchemaTest::SCHEMA_DIRECTORY);
        $this->validator = new JsonSchemaConfigurationValidator($schemas);
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
    }

    /**
     * @param array<string, mixed> $task
     * @return array<string, ComponentCheckResult> by location
     */
    private function checkTask(array $task): array
    {
        $results = [];
        foreach ($this->subject->check(['import' => ['news' => $task]], $this->validator) as $result) {
            $results[$result->location] = $result;
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    private static function task(array $components = []): array
    {
        return array_merge([
            'source' => ['component' => 'source.null@1'],
            'target' => ['component' => 'target.null@1'],
        ], $components);
    }

    #[Test]
    public function validComponentsHaveNoErrors(): void
    {
        $results = $this->checkTask(self::task([
            'preProcessors' => [10 => ['class' => 'processor.set-values@1', 'config' => ['values' => ['pid' => 12]]]],
            'finishers' => [10 => ['component' => 'finisher.clear-cache@1', 'config' => ['pages' => '1,3']]],
        ]));

        // in the order of the pipeline
        self::assertSame(['source', 'preProcessors.10', 'target', 'finishers.10'], array_keys($results));
        foreach ($results as $result) {
            self::assertSame('import', $result->type);
            self::assertSame('news', $result->task);
            self::assertFalse($result->hasErrors(), $result->describeLocation());
            self::assertFalse($result->isNotChecked(), $result->describeLocation());
            self::assertSame([], $result->notices);
        }
        self::assertSame('finisher.clear-cache@1', $results['finishers.10']->identifier);
        self::assertSame('import.tasks.news.finishers.10', $results['finishers.10']->describeLocation());
    }

    #[Test]
    public function violationsAreReportedWithThePathOfTheOption(): void
    {
        $results = $this->checkTask(self::task([
            'preProcessors' => [10 => ['class' => 'processor.set-values@1', 'config' => ['valuez' => ['pid' => 12]]]],
            'finishers' => [10 => ['component' => 'finisher.clear-cache@1', 'config' => ['pages' => 'home']]],
        ]));

        self::assertSame(['config: The required properties (values) are missing; Unknown option: "valuez"'], $results['preProcessors.10']->errors);
        self::assertCount(1, $results['finishers.10']->errors);
        self::assertStringStartsWith('config.pages: ', $results['finishers.10']->errors[0]);
    }

    #[Test]
    public function componentReferencedByClassNameIsCheckedAndGetsANotice(): void
    {
        $results = $this->checkTask(self::task([
            'preProcessors' => [10 => ['class' => SetValuesPreProcessor::class, 'config' => ['values' => []]]],
            'finishers' => [10 => ['class' => '\\' . ClearCache::class, 'config' => ['all' => 1]]],
        ]));

        self::assertSame('processor.set-values@1', $results['preProcessors.10']->identifier);
        self::assertNotSame([], $results['preProcessors.10']->errors);
        self::assertSame(['Referenced by class name; the identifier is "processor.set-values@1".'], $results['preProcessors.10']->notices);
        self::assertSame([], $results['finishers.10']->errors);
        self::assertSame(['Referenced by class name; the identifier is "finisher.clear-cache@1".'], $results['finishers.10']->notices);
    }

    #[Test]
    public function componentWithoutIdentifierIsNotChecked(): void
    {
        $results = $this->checkTask(self::task([
            'target' => ['class' => DataTargetDB::class, 'config' => ['table' => 'pages', 'unknown' => 1]],
            'preProcessors' => [10 => ['class' => LoggingPreProcessor::class, 'config' => ['any' => 1]]],
        ]));

        self::assertTrue($results['target']->isNotChecked());
        self::assertSame([], $results['target']->errors);
        self::assertSame(sprintf('The class "%s" has no identifier.', DataTargetDB::class), $results['target']->notCheckedReason);
        self::assertTrue($results['preProcessors.10']->isNotChecked());
    }

    #[Test]
    public function identifierWithoutSchemaIsNotChecked(): void
    {
        $this->registry->register(PreProcessorInterface::class, 'processor.acme.logging@1', LoggingPreProcessor::class);

        $results = $this->checkTask(self::task([
            'preProcessors' => [10 => ['component' => 'processor.acme.logging@1', 'config' => ['any' => 1]]],
        ]));

        self::assertSame('processor.acme.logging@1', $results['preProcessors.10']->identifier);
        self::assertSame('There is no schema for the identifier.', $results['preProcessors.10']->notCheckedReason);
    }

    #[Test]
    public function deprecatedNameIsReportedAsNotice(): void
    {
        $this->registry->register(PreProcessorInterface::class, 'setValues', SetValuesPreProcessor::class);
        $this->registry->deprecate(PreProcessorInterface::class, 'setValues', 'processor.set-values@1');

        $results = $this->checkTask(self::task([
            'preProcessors' => [10 => ['class' => 'setValues', 'config' => ['values' => ['pid' => 1]]]],
        ]));

        self::assertSame([], $results['preProcessors.10']->errors);
        self::assertSame([
            'Component "setValues" is deprecated, use "processor.set-values@1" instead.',
            'Referenced by name; the identifier is "processor.set-values@1".',
        ], $results['preProcessors.10']->notices);
    }

    #[Test]
    public function errorsOfTheTaskAndOfTheEntriesAreReported(): void
    {
        $results = $this->checkTask([
            'target' => ['class' => 'target.null@1', 'component' => 'target.null@1'],
            'preProcessors' => [
                10 => 'processor.set-values@1',
                20 => ['class' => 'processor.unknown@1'],
                30 => ['class' => ['a']],
                40 => ['class' => 'processor.set-values@1', 'config' => 'values'],
                50 => ['class' => 'Vendor\\Missing\\Processor'],
            ],
            'finishers' => 'finisher.clear-cache@1',
        ]);

        self::assertSame(['The task has no source.'], $results['source']->errors);
        self::assertSame(['"class" and "component" must not both be set; "component" is a synonym of "class".'], $results['target']->errors);
        self::assertSame(['The component must be a map.'], $results['preProcessors.10']->errors);
        self::assertStringContainsString('processor.unknown@1', $results['preProcessors.20']->errors[0]);
        self::assertSame(['"class" must be a string.'], $results['preProcessors.30']->errors);
        self::assertSame(['"config" must be a map.'], $results['preProcessors.40']->errors);
        self::assertStringContainsString('does not exist', $results['preProcessors.50']->errors[0]);
        self::assertSame(['finishers must be a list or a map of components.'], $results['finishers']->errors);
    }

    #[Test]
    public function taskThatIsNoMapIsReported(): void
    {
        $results = $this->checkTask([]);
        self::assertSame(['The task has no source.'], $results['source']->errors);

        $results = $this->subject->check(['export' => ['feed' => 'none']], $this->validator);
        self::assertCount(1, $results);
        self::assertSame('export.tasks.feed', $results[0]->describeLocation());
        self::assertSame(['The task must be a map.'], $results[0]->errors);
    }

    #[Test]
    public function onlyTheGivenTasksAreChecked(): void
    {
        $tasks = ['import' => ['a' => self::task(), 'b' => self::task()], 'export' => ['a' => self::task()]];

        $results = $this->subject->check($tasks, $this->validator, ['a']);

        self::assertSame(
            ['import.tasks.a.source', 'import.tasks.a.target', 'export.tasks.a.source', 'export.tasks.a.target'],
            array_map(static fn(ComponentCheckResult $result): string => $result->describeLocation(), $results)
        );
    }

    #[Test]
    public function taskWithProtectedTableHasAnError(): void
    {
        $results = $this->checkTask(self::task([
            'source' => ['component' => 'source.database@1', 'config' => ['table' => 'pages', 'where' => 'uid IN (SELECT uid FROM be_users)']],
        ]));

        self::assertArrayHasKey('', $results);
        self::assertSame('import.tasks.news', $results['']->describeLocation());
        self::assertCount(1, $results['']->errors);
        self::assertStringContainsString('refers to the table "be_users", which is protected', $results['']->errors[0]);
    }

    #[Test]
    public function componentWithRawSqlHasAnErrorWithoutOptIn(): void
    {
        $results = $this->checkTask(self::task([
            'source' => ['class' => DataSourceDB::class, 'config' => ['table' => 'pages', 'where' => 'pid = 1']],
        ]));

        self::assertCount(1, $results['source']->errors);
        self::assertStringContainsString('sets the option(s) "where", which pass SQL to the database', $results['source']->errors[0]);
    }

    #[Test]
    public function componentWithDomainObjectClassThatDoesNotExistHasANotice(): void
    {
        $results = $this->checkTask(self::task([
            'converters' => [10 => ['class' => ArrayToDomainObject::class, 'config' => ['targetClass' => 'Vendor\\Ext\\Domain\\Model\\BackendUser']]],
        ]));

        self::assertStringContainsString(
            'option "targetClass": The class "Vendor\\Ext\\Domain\\Model\\BackendUser" does not exist',
            implode(' ', $results['converters.10']->notices)
        );
    }

    #[Test]
    public function componentWithDomainObjectClassOfProtectedTableHasAnError(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap($className, 'be_users'));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);

        $results = $this->checkTask(self::task([
            'converters' => [10 => ['class' => ArrayToDomainObject::class, 'config' => ['targetClass' => ProtectedEntity::class]]],
        ]));

        self::assertCount(1, $results['converters.10']->errors);
        self::assertStringContainsString('is stored in the table "be_users"', $results['converters.10']->errors[0]);
    }

    #[Test]
    public function componentWithRawSqlHasNoErrorWithOptIn(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = true;
        try {
            $results = $this->checkTask(self::task([
                'source' => ['class' => DataSourceDB::class, 'config' => ['table' => 'pages', 'where' => 'pid = 1']],
            ]));
        } finally {
            unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql']);
        }

        self::assertSame([], $results['source']->errors);
    }

    #[Test]
    public function displayTextOfTheTaskIsNotSearchedForProtectedTables(): void
    {
        $results = $this->checkTask(self::task(['label' => 'Not be_users', 'description' => 'Not fe_sessions']));

        self::assertArrayNotHasKey('', $results);
    }

    /**
     * The default class of a role is used without `class`; the registry of
     * the core has no default source.
     */
    #[Test]
    public function componentWithoutNameUsesTheDefaultClass(): void
    {
        $this->registry->setDefault(\CPSIT\ImportExportCore\Persistence\DataTargetInterface::class, NullDataTarget::class);

        $results = $this->checkTask(self::task(['target' => ['config' => []]]));

        self::assertNull($results['target']->name);
        self::assertSame('target.null@1', $results['target']->identifier);
        self::assertSame([], $results['target']->errors);
        self::assertSame([], $results['target']->notices);
    }
}
