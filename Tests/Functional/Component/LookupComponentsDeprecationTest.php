<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Functional\Component;

use CPSIT\ImportExportCore\Dbal\LookupPreProcessor;
use CPSIT\T3importExport\Component\PostProcessor\SetL10nParent;
use CPSIT\T3importExport\Component\PreProcessor\LookUpDB;
use CPSIT\T3importExport\Utility\DeprecationUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * `LookUpDB` and `SetL10nParent` are deprecated in favour of the core
 * pre-processor `processor.lookup@1` (#235); they keep working until 5.0.
 */
#[CoversClass(LookUpDB::class)]
#[CoversClass(SetL10nParent::class)]
class LookupComponentsDeprecationTest extends FunctionalTestCase
{
    // typo3/cms-install is required by t3extension_tools
    protected array $coreExtensionsToLoad = ['install'];

    protected array $testExtensionsToLoad = [
        't3extension_tools',
        't3import_export',
    ];

    /**
     * @var list<string>
     */
    protected array $deprecations = [];

    /**
     * The tests use SQL in options, which needs the opt-in
     */
    protected array $configurationToUseInTestInstance = [
        'EXTCONF' => ['t3import_export' => ['allowRawSql' => true]],
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        DeprecationUtility::reset();
        set_error_handler(
            function (int $level, string $message): bool {
                $this->deprecations[] = $message;
                return true;
            },
            E_USER_DEPRECATED
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        restore_error_handler();
        DeprecationUtility::reset();
        parent::tearDown();
    }

    private function assertDeprecationNames(string $deprecated): void
    {
        self::assertCount(1, $this->deprecations);
        self::assertStringContainsString($deprecated . ' is deprecated since 4.5', $this->deprecations[0]);
        self::assertStringContainsString(
            'Use processor.lookup@1 (' . LookupPreProcessor::class . ').',
            $this->deprecations[0]
        );
        self::assertStringContainsString(DeprecationUtility::LOOKUP_ISSUE_URL, $this->deprecations[0]);
    }

    #[Test]
    public function lookUpDbTriggersDeprecationOnceAndStillLooksUp(): void
    {
        $subject = $this->get(LookUpDB::class);
        $configuration = [
            'targetField' => 'parent',
            'select' => [
                'table' => 'pages',
                'fields' => 'uid',
                'where' => [
                    'AND' => [
                        'condition' => 'slug=',
                        'value' => 'parentSlug',
                    ],
                ],
                'singleRow' => 1,
            ],
            'fields' => [
                'uid' => ['mapTo' => 'parentUid'],
            ],
        ];
        $first = ['parentSlug' => '/subpage-1'];
        $second = ['parentSlug' => '/subpage-2'];

        self::assertTrue($subject->process($configuration, $first));
        self::assertTrue($subject->process($configuration, $second));
        self::assertSame(2, $first['parentUid']);
        self::assertSame(3, $second['parentUid']);
        $this->assertDeprecationNames(LookUpDB::class);
    }

    #[Test]
    public function setL10nParentTriggersDeprecationOnceAndStillSetsParent(): void
    {
        $subject = $this->get(SetL10nParent::class);
        $configuration = [
            'subject' => ['parentField' => 'parentTitle'],
            'parent' => ['table' => 'pages', 'matchField' => 'title', 'identityField' => 'uid'],
        ];
        $first = ['parentTitle' => 'Subpage 1'];
        $second = ['parentTitle' => 'Unknown page'];
        $record = [];

        self::assertTrue($subject->process($configuration, $first, $record));
        self::assertFalse($subject->process($configuration, $second, $record));
        self::assertSame(2, $first['l10n_parent']);
        self::assertArrayNotHasKey('l10n_parent', $second);
        $this->assertDeprecationNames(SetL10nParent::class);
    }
}
