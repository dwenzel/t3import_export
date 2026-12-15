<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Security;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use CPSIT\ImportExportCore\Exception\InvalidConfigurationException;
use CPSIT\ImportExportCore\Factory\ComponentFactoryInterface;
use CPSIT\ImportExportCore\Factory\ComponentRegistry;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\ImportExportCore\Persistence\NullDataSource;
use CPSIT\ImportExportCore\Persistence\NullDataTarget;
use CPSIT\T3importExport\Component\Converter\ArrayToDomainObject;
use CPSIT\T3importExport\Component\Initializer\DeleteFromTable;
use CPSIT\T3importExport\Component\Initializer\UpdateTable;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Persistence\DataSourceDB;
use CPSIT\T3importExport\Persistence\DataSourceDynamicRepository;
use CPSIT\T3importExport\Persistence\DataTargetDB;
use CPSIT\T3importExport\Security\RawSqlOptions;
use CPSIT\T3importExport\Security\TableAccessCheck;
use CPSIT\T3importExport\Security\TableCheckingTransferTaskFactory;
use CPSIT\T3importExport\Tests\Unit\Fixtures\Domain\Model\ProtectedEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;

/**
 * SQL fragments in task configuration need the opt-in `allowRawSql`; with it,
 * fragments are checked (safety net)
 */
#[CoversClass(TableAccessCheck::class)]
#[CoversClass(RawSqlOptions::class)]
#[CoversClass(TableCheckingTransferTaskFactory::class)]
final class RawSqlTest extends TestCase
{
    private TableAccessCheck $subject;

    protected function setUp(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        $this->subject = new TableAccessCheck();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']);
        GeneralUtility::purgeInstances();
    }

    private function allowRawSql(mixed $value = true): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['t3import_export']['allowRawSql'] = $value;
    }

    /**
     * @return array<string, array{mixed, bool}>
     */
    public static function settingDataProvider(): array
    {
        return [
            'true' => [true, true],
            'integer 1' => [1, false],
            'string "1"' => ['1', false],
            'string "true"' => ['true', false],
            'false' => [false, false],
            'list' => [[true], false],
        ];
    }

    #[Test]
    #[DataProvider('settingDataProvider')]
    public function onlyTrueAllowsRawSql(mixed $setting, bool $expected): void
    {
        $this->allowRawSql($setting);

        self::assertSame($expected, $this->subject->isRawSqlAllowed());
    }

    #[Test]
    public function rawSqlIsNotAllowedByDefault(): void
    {
        self::assertFalse($this->subject->isRawSqlAllowed());
    }

    #[Test]
    public function rawSqlOptionsAreRefusedWithoutOptIn(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('The configuration of DeleteFromTable sets the option(s) "where"');

        $this->subject->assertRawSqlAllowed(['where' => 'uid = 1', 'join.condition' => ''], 'The configuration of DeleteFromTable');
    }

    #[Test]
    public function emptyRawSqlOptionsAreAcceptedWithoutOptIn(): void
    {
        $this->subject->assertRawSqlAllowed(['where' => '', 'join.condition' => null], 'The configuration');

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenFragmentDataProvider(): array
    {
        $fragments = [
            'statement separator' => ['uid = 1; DELETE FROM pages'],
            'line comment' => ['uid = 1 -- x'],
            'hash comment' => ['uid = 1 # x'],
            'block comment' => ['uid = 1 /* x'],
            'end of block comment' => ['x */ uid = 1'],
            'unicode identifier, double quote' => ['U&"\0062e_users" IS NULL'],
            'unicode identifier, single quote, lower case' => ["title = u&'\\0041'"],
            'function prefix query_to_xml' => ['query_to_xml_and_xmlschema(\'x\', true, true, \'\') IS NULL'],
            'function prefix dblink' => ['dblink_exec(\'x\') IS NULL'],
            'schema with table' => ['uid IN (SELECT 1 FROM MySQL.user)'],
            'unbalanced single quote' => ["title = 'x"],
            'unbalanced double quote' => ['title = "x'],
            'unbalanced backtick' => ['`title = 1'],
            'dollar quoting' => ['title = $$x$$'],
            'ends inside a literal, even counts' => ['uid > 0 AND "\'" <> \'x'],
            'backslash' => ["title = 'a\\' OR 1 = 1 OR 'b'"],
        ];
        foreach ([
            'prepare', 'execute', 'deallocate', 'handler', 'load_file', 'outfile',
            'dumpfile', 'infile', 'copy', 'lo_import', 'lo_export', 'pg_read_file',
            'pg_read_binary_file', 'pg_ls_dir', 'pg_stat_file', 'information_schema',
            'performance_schema', 'mysql', 'sys', 'pg_catalog', 'ts_stat', 'ts_rewrite', 'set_config',
            'pg_ls_waldir', 'pg_ls_logdir', 'pg_ls_tmpdir', 'load_extension',
        ] as $token) {
            $fragments['token ' . $token] = ['uid IN (SELECT 1 FROM ' . strtoupper($token) . ')'];
        }

        return $fragments;
    }

    #[Test]
    #[DataProvider('forbiddenFragmentDataProvider')]
    public function forbiddenFragmentsAreRefusedWithOptIn(string $fragment): void
    {
        $this->allowRawSql();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $this->subject->assertRawSqlAllowed(['where' => $fragment], 'The configuration');
    }

    #[Test]
    public function stringsInArraysAreCheckedWithOptIn(): void
    {
        $this->allowRawSql();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);
        $this->expectExceptionMessage('the option "select.condition.table"');

        $this->subject->assertRawSqlAllowed(['select.condition' => ['table' => '1 = 1; SELECT 1']], 'The configuration');
    }

    #[Test]
    public function expressionsAreCheckedAfterEvaluation(): void
    {
        $this->allowRawSql();

        $this->subject->assertRawSqlAllowed(['where' => ['expression' => '"a" ~ ";"']], 'The configuration');

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function protectedTablesInFragmentsAreRefusedWithOptIn(): void
    {
        $this->allowRawSql();

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CONFIGURATION_REFERS_TO_PROTECTED_TABLE);

        $this->subject->assertRawSqlAllowed(['where' => 'uid IN (SELECT uid FROM be_users)'], 'The configuration');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acceptedFragmentDataProvider(): array
    {
        return [
            'comparison' => ['pid = 1 AND hidden = 0'],
            'token that only starts with a forbidden one' => ['sys_language_uid = 0 AND copyright = \'\''],
            'join condition' => ['tx_news.uid = pages.uid'],
            'balanced quotes' => ["title = 'it''s' AND `pid` = 1"],
            'quote of another kind in a literal' => ["title = \"a'b\" AND subtitle = 'c\"d'"],
        ];
    }

    #[Test]
    #[DataProvider('acceptedFragmentDataProvider')]
    public function otherFragmentsAreAcceptedWithOptIn(string $fragment): void
    {
        $this->allowRawSql();

        $this->subject->assertRawSqlAllowed(['where' => $fragment, 'join.condition' => $fragment], 'The configuration');

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function dollarQuotingDoesNotHideAProtectedTable(): void
    {
        self::assertSame('be_users', $this->subject->findDeniedTable('uid IN (SELECT uid FROM $q$be_users$q$)'));
    }

    #[Test]
    public function invalidUtf8DoesNotHideAProtectedTable(): void
    {
        self::assertSame('be_users', $this->subject->findDeniedTable("\xff be_users"));
        self::assertNull($this->subject->findDeniedTable("\xff"));
    }

    /**
     * In a separate process: the expressions must not be compiled (with JIT)
     * before the limits are set
     */
    #[Test]
    #[RunInSeparateProcess]
    public function failingRegularExpressionRefusesTheValue(): void
    {
        $jit = ini_get('pcre.jit');
        $backtrackLimit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            self::assertNotNull($this->subject->findDeniedTable('pages uid'));
            $this->allowRawSql();
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);
            $this->subject->assertRawSqlAllowed(['where' => 'pid = 1'], 'The configuration');
        } finally {
            ini_set('pcre.jit', (string)$jit);
            ini_set('pcre.backtrack_limit', (string)$backtrackLimit);
        }
    }

    /**
     * @return array<string, array{class-string, array<string, mixed>, array<string, mixed>}>
     */
    public static function rawSqlOptionsDataProvider(): array
    {
        return [
            'DataSourceDB, SQL' => [
                DataSourceDB::class,
                ['table' => 'pages', 'where' => 'pid = 1', 'join' => ['table' => 'tt_content', 'condition' => 'tt_content.pid = pages.uid'], 'fields' => 'uid,title', 'groupBy' => 'pid', 'orderBy' => 'title', 'limit' => 5],
                ['where' => 'pid = 1', 'join.condition' => 'tt_content.pid = pages.uid'],
            ],
            'DataSourceDB, structured' => [
                DataSourceDB::class,
                ['table' => 'pages', 'where' => ['pid' => 1], 'filter' => [['field' => 'uid', 'op' => '>', 'value' => 1]]],
                [],
            ],
            'DataSourceDB, expressions' => [
                DataSourceDB::class,
                ['table' => 'pages', 'where' => ['expression' => '"pid = 1"'], 'join' => ['expression' => 'x']],
                ['where' => ['expression' => '"pid = 1"'], 'join' => ['expression' => 'x']],
            ],
            'LookUpDB' => [
                LookUpDB::class,
                ['targetField' => 'x', 'select' => [
                    'table' => 'pages',
                    'fields' => 'uid',
                    'where' => [
                        'AND' => ['condition' => 'pid =', 'value' => 'pid'],
                        'OR' => ['condition' => 'uid ='],
                        'IN' => ['field' => 'uid', 'values' => ['field' => 'list']],
                    ],
                    'join' => ['table' => 'a', 'condition' => 'a.uid = pages.uid'],
                    'leftJoin' => ['table' => 'b', 'condition' => 'b.uid = pages.uid'],
                ]],
                [
                    'select.where.AND.condition' => 'pid =',
                    'select.where.OR.condition' => 'uid =',
                    'select.where.IN.field' => 'uid',
                    'select.join.condition' => 'a.uid = pages.uid',
                    'select.leftJoin.condition' => 'b.uid = pages.uid',
                ],
            ],
            'LookUpDB, condition of the join as map' => [
                LookUpDB::class,
                ['targetField' => 'x', 'select' => ['table' => 'pages', 'join' => ['table' => 'a'], 'condition' => ['table' => 'a.uid = pages.uid']]],
                ['select.condition.table' => 'a.uid = pages.uid'],
            ],
            'LookUpDB, where as string' => [
                LookUpDB::class,
                ['targetField' => 'x', 'select' => ['table' => 'pages', 'where' => 'pid = 1']],
                ['select.where' => 'pid = 1'],
            ],
            'DeleteFromTable' => [DeleteFromTable::class, ['table' => 'pages', 'where' => 'pid = 1'], ['where' => 'pid = 1']],
            'UpdateTable, values are bound' => [
                UpdateTable::class,
                ['table' => 'pages', 'where' => 'pid = 1', 'setFields' => ['title' => 'x; DROP']],
                ['where' => 'pid = 1'],
            ],
            'other component' => [DataTargetDB::class, ['table' => 'pages', 'where' => 'x'], []],
        ];
    }

    /**
     * @param class-string $className
     * @param array<string, mixed> $configuration
     * @param array<string, mixed> $expected
     */
    #[Test]
    #[DataProvider('rawSqlOptionsDataProvider')]
    public function rawSqlOptionsAreFound(string $className, array $configuration, array $expected): void
    {
        self::assertSame($expected, RawSqlOptions::of($className, $configuration));
    }

    private function createFactory(ComponentFactoryInterface $componentFactory): TableCheckingTransferTaskFactory
    {
        $registry = new ComponentRegistry();
        $registry->setDefault(DataSourceInterface::class, DataSourceDB::class);

        return new TableCheckingTransferTaskFactory($componentFactory, null, $registry);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function taskWithRawSqlDataProvider(): array
    {
        return [
            'default source' => [[
                'source' => ['config' => ['table' => 'pages', 'where' => 'pid = 1']],
                'target' => ['class' => NullDataTarget::class],
            ]],
            'source by class name' => [[
                'source' => ['class' => '\\' . DataSourceDB::class, 'config' => ['table' => 'pages', 'join' => ['table' => 'a', 'condition' => 'a.uid = pages.uid']]],
                'target' => ['class' => NullDataTarget::class],
            ]],
            'initializer' => [[
                'source' => ['class' => NullDataSource::class],
                'target' => ['class' => NullDataTarget::class],
                'initializers' => [10 => ['class' => UpdateTable::class, 'config' => ['table' => 'pages', 'where' => 'pid = 1', 'setFields' => ['title' => 'x']]]],
            ]],
            'pre-processor' => [[
                'source' => ['class' => NullDataSource::class],
                'target' => ['class' => NullDataTarget::class],
                'preProcessors' => [10 => ['component' => LookUpDB::class, 'config' => ['targetField' => 'x', 'select' => ['table' => 'pages', 'where' => 'pid = 1']]]],
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[Test]
    #[DataProvider('taskWithRawSqlDataProvider')]
    public function taskWithRawSqlIsRefusedWithoutOptInBeforeComponentsAreCreated(array $settings): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);
        $this->expectExceptionMessage('The configuration of task "news"');

        $this->createFactory($componentFactory)->create('news', $settings);
    }

    #[Test]
    public function emptyComponentDoesNotHideTheClass(): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_NOT_ALLOWED);

        $this->createFactory($componentFactory)->create('news', [
            'source' => ['class' => NullDataSource::class],
            'target' => ['class' => NullDataTarget::class],
            'initializers' => [10 => ['component' => '', 'class' => DeleteFromTable::class, 'config' => ['table' => 'pages', 'where' => 'pid = 1']]],
        ]);
    }

    #[Test]
    public function taskWithForbiddenSqlIsRefusedWithOptIn(): void
    {
        $this->allowRawSql();
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_RAW_SQL_REFUSED);

        $this->createFactory($componentFactory)->create('news', [
            'source' => ['config' => ['table' => 'pages', 'where' => 'pid = 1; SELECT 1']],
            'target' => ['class' => NullDataTarget::class],
        ]);
    }

    #[Test]
    public function taskWithRawSqlIsCreatedWithOptIn(): void
    {
        $this->allowRawSql();
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::exactly(2))->method('create')
            ->willReturnOnConsecutiveCalls(new NullDataSource(), new NullDataTarget());

        $task = $this->createFactory($componentFactory)->create('news', [
            'source' => ['config' => ['table' => 'pages', 'where' => 'pid = 1']],
            'target' => ['class' => NullDataTarget::class],
        ]);

        self::assertSame('news', $task->getIdentifier());
    }

    #[Test]
    public function taskWithStructuredConditionsIsCreatedWithoutOptIn(): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::exactly(2))->method('create')
            ->willReturnOnConsecutiveCalls(new NullDataSource(), new NullDataTarget());

        $task = $this->createFactory($componentFactory)->create('news', [
            'source' => ['config' => ['table' => 'pages', 'where' => ['pid' => 1], 'fields' => 'uid,title', 'orderBy' => 'title desc']],
            'target' => ['class' => NullDataTarget::class],
        ]);

        self::assertSame('news', $task->getIdentifier());
    }

    #[Test]
    public function taskWithClassThatDoesNotExistIsRefusedBeforeComponentsAreCreated(): void
    {
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_CLASS_NOT_FOUND);
        $this->expectExceptionMessage('The configuration of task "news" (source), option "class"');

        $this->createFactory($componentFactory)->create('news', [
            'source' => ['class' => DataSourceDynamicRepository::class, 'config' => ['class' => 'CPSIT\\T3importExport\\Tests\\Unit\\Fixtures\\Domain\\Model\\BackendUser']],
            'target' => ['class' => NullDataTarget::class],
        ]);
    }

    #[Test]
    public function taskWithTargetClassOfProtectedTableIsRefusedBeforeComponentsAreCreated(): void
    {
        $dataMapFactory = $this->createStub(DataMapFactory::class);
        $dataMapFactory->method('buildDataMap')
            ->willReturnCallback(static fn(string $className): DataMap => new DataMap($className, 'be_users'));
        GeneralUtility::addInstance(DataMapFactory::class, $dataMapFactory);
        $componentFactory = $this->createMock(ComponentFactoryInterface::class);
        $componentFactory->expects(self::never())->method('create');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionCode(TableAccessCheck::ERROR_TABLE_PROTECTED);

        $this->createFactory($componentFactory)->create('news', [
            'source' => ['class' => NullDataSource::class],
            'target' => ['class' => NullDataTarget::class],
            'converters' => [10 => ['class' => ArrayToDomainObject::class, 'config' => ['targetClass' => ProtectedEntity::class]]],
        ]);
    }
}
