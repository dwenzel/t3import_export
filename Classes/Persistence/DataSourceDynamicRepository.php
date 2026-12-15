<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\ComparisonInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

#[AsComponent('source.extbase-repository@1')]
class DataSourceDynamicRepository implements DataSourceInterface, ConfigurableInterface
{
    use ConfigurableTrait;

    final public const string LOGICAL_AND = 'and';
    final public const string LOGICAL_OR = 'or';
    final public const string LOGICAL_NOT = 'not';

    final public const string GREATER_THAN = 'greaterthan';
    final public const string LESS_THAN = 'lessthan';

    final public const string GREATER_THAN_OR_EQUALS = 'greaterthanorequals';
    final public const string LESS_THAN_OR_EQUALS = 'lessthanorequals';

    final public const string LIKE = 'like';
    final public const string EQUALS = 'equals';
    final public const string CONTAINS = 'contains';
    final public const string IN = 'in';

    final public const string OPERAND_NOW = 'now';
    final public const string OPERAND_YESTERDAY = 'yesterday';
    final public const string OPERAND_TODAY = 'today';
    final public const string OPERAND_TOMORROW = 'tomorrow';

    /**
     * temporal operands
     */
    final public const array TEMPORAL_OPERANDS = [
        self::OPERAND_NOW, self::OPERAND_YESTERDAY, self::OPERAND_TODAY, self::OPERAND_TOMORROW,
    ];

    /**
     * Tells if a given configuration is valid
     */
    public function isConfigurationValid(array $configuration): bool
    {
        if (!empty($configuration['class'])) {
            return true;
        }
        return false;
    }

    /**
     * Fetches records from a data source.
     *
     * @param array $configuration Source query configuration
     * @return array Array of records or empty array
     */
    public function getRecords(array $configuration): iterable
    {
        $class = $configuration['class'];
        $this->assertClassAllowed((string)$class);
        $this->assertPropertyPathsAllowed((string)$class, $configuration['constraints'] ?? []);
        $repository = $this->getRepositoryFromEntityClass($class);
        // the repository is found by its name, which need not match the class
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertRepositoryAllowed($repository);

        return $this->toRecordArray($this->fetchResultWithRepository($repository, $configuration));
    }

    /**
     * Converts domain objects to arrays of their properties. The processor of the
     * core does not know Extbase and processes records as arrays.
     */
    protected function toRecordArray(iterable $records): array
    {
        $recordArray = [];
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        foreach ($records as $key => $record) {
            if (is_object($record)) {
                // also the related objects that are loaded
                $tableAccessCheck->assertObjectGraphAllowed($record);
            }
            if (is_object($record) && method_exists($record, '_getCleanProperties')) {
                $record = $record->_getCleanProperties();
            }
            $recordArray[$key] = $record;
        }

        return $recordArray;
    }

    /**
     * Refuses a class that Extbase maps to a protected table, or whose
     * relations reach one, see `TableAccessCheck::assertClassAllowed()`
     */
    private function assertClassAllowed(string $className): void
    {
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertClassAllowed($className);
    }

    /**
     * Refuses a property path in the constraints (`author.group.title`) of
     * which a table is protected, see `TableAccessCheck::assertPropertyPathAllowed()`
     */
    private function assertPropertyPathsAllowed(string $className, mixed $constraints): void
    {
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        foreach ($this->propertyPaths($constraints) as $propertyPath) {
            $tableAccessCheck->assertPropertyPathAllowed($className, $propertyPath);
        }
    }

    /**
     * @return list<string> the property paths of the constraints
     */
    private function propertyPaths(mixed $constraints): array
    {
        if (!is_array($constraints)) {
            return [];
        }
        $criteria = [
            self::EQUALS, self::LIKE, self::CONTAINS, self::IN, self::GREATER_THAN,
            self::LESS_THAN, self::GREATER_THAN_OR_EQUALS, self::LESS_THAN_OR_EQUALS,
        ];
        $paths = [];
        foreach ($constraints as $key => $value) {
            $key = strtolower((string)$key);
            if (in_array($key, [self::LOGICAL_AND, self::LOGICAL_OR, self::LOGICAL_NOT], true)) {
                $paths = [...$paths, ...$this->propertyPaths($value)];
            } elseif (in_array($key, $criteria, true) && is_array($value)) {
                foreach (array_keys($value) as $propertyPath) {
                    $paths[] = (string)$propertyPath;
                }
            }
        }

        return $paths;
    }

    /**
     * @return Repository object
     * @throws MissingClassException
     */
    private function getRepositoryFromEntityClass($entityClassName)
    {
        $result = $this->findRepositoryByManipulateEntityName($entityClassName);

        if (!$result) {
            throw new MissingClassException('Entity: ' . $entityClassName . 'could not be resolved');
        }

        return $result;
    }

    /**
     * @return Repository object
     * @throws MissingClassException
     */
    private function findRepositoryByManipulateEntityName($entityClassName)
    {
        $entityClassName .= 'Repository';
        $entityRepositoryName = str_replace('\\Model\\', '\\Repository\\', $entityClassName);

        /**
         * Note: We use ObjectManager here in order to simplify DI for Repositories
         * fixme: find a solution with
         * @todo usage of obsolete ObjectManagerInterface removed, check if GeneralUtility can be used for
         * instantiation
         */
        // $objectManager = GeneralUtility::makeInstance(ObjectManagerInterface::class);

        $result = GeneralUtility::makeInstance($entityRepositoryName);

        if (!$result) {
            throw new MissingClassException('Repository: ' . $entityClassName . 'could not be resolved');
        }

        return $result;
    }

    /**
     * @param Repository $repository
     * @param array $config
     *
     * @return QueryResultInterface
     */
    private function fetchResultWithRepository($repository, $config)
    {
        $query = $repository->createQuery();
        $this->configStoragePids($query, $config);
        $this->configLanguageIds($query, $config);

        $constraints = [];
        if (!empty($config['constraints'])) {
            $constraints = $config['constraints'];
        }

        if (!empty($constraints) && is_array($constraints)) {
            // if no logical conjunction is set as first AND ONLY element
            // set and to default
            $firstKey = strtolower(array_key_first($constraints));
            if (count($constraints) != 1 ||
                (
                    count($constraints) == 1 &&
                    (
                        $firstKey !== self::LOGICAL_AND &&
                        $firstKey !== self::LOGICAL_OR
                    )
                )
            ) {
                $constraints = [self::LOGICAL_AND => $constraints];
            }
        }

        $constrainsObjects = $this->generateConstrainForQuery($query, $constraints);
        if (count($constrainsObjects) > 0) {
            $query->matching($constrainsObjects[0]);
        }

        // limit and offset
        if (!empty($config['limit'])) {
            $query->setLimit((int)$config['limit']);
        }

        if (!empty($config['offset'])) {
            $query->setOffset((int)$config['offset']);
        }

        return $query->execute();
    }

    /**
     * @param QueryInterface $query
     * @param array $config
     */
    private function configStoragePids($query, $config)
    {
        if (!empty($config['storagePids'])) {
            // remove all space char's and explode the pid string (comma separated)
            $pids = GeneralUtility::intExplode(',', $config['storagePids'], true);
            $querySettings = $query->getQuerySettings();
            if (!empty($pids)) {
                $querySettings->setRespectStoragePage(true);
                $querySettings->setStoragePageIds($pids);
                $query->setQuerySettings($querySettings);

                return;
            }
        }
        $query->getQuerySettings()->setRespectStoragePage(false);
    }

    /**
     * @param QueryInterface $query
     * @param array $config
     */
    private function configLanguageIds($query, $config)
    {
        if (!empty($config['languageId'])) {
            // remove all space char's and explode the pid string (comma separated)
            $langUid = (int)$config['languageId'];
            if (!empty($langUid)) {
                $querySettings = $query->getQuerySettings();
                $querySettings->setRespectSysLanguage(false);
                $languageAspect = $querySettings->getLanguageAspect();
                $querySettings->setLanguageAspect(new LanguageAspect(
                    $langUid,
                    $langUid,
                    $languageAspect->getOverlayType(),
                    $languageAspect->getFallbackChain()
                ));

                return;
            }
        }
        $query->getQuerySettings()->setRespectSysLanguage(true);
    }

    /**
     * @param QueryInterface $query
     *
     * @return array
     */
    private function generateConstrainForQuery($query, $config, $negative = false)
    {
        $constrains = [];
        foreach ($config as $key => $value) {
            // LOGICAL CONJUNCTION
            if (strtolower((string)$key) === self::LOGICAL_AND) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], $negative);
                if (count($subConstrains) === 1) {
                    $constrains[] = $subConstrains[0];
                } elseif ($subConstrains !== []) {
                    $constrains[] = $query->logicalAnd(...$subConstrains);
                }
            } elseif (strtolower((string)$key) === self::LOGICAL_OR) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], $negative);
                if (count($subConstrains) === 1) {
                    $constrains[] = $subConstrains[0];
                } elseif ($subConstrains !== []) {
                    $constrains[] = $query->logicalOr(...$subConstrains);
                }
            } elseif (strtolower((string)$key) === self::LOGICAL_NOT) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], !$negative);
                if (!empty($subConstrains)) {
                    $constrains = array_merge($constrains, $subConstrains);
                }
            }

            // LOGICAL CRITERION
            if (strtolower((string)$key) === self::EQUALS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->equals($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::LIKE) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->like($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::CONTAINS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->contains($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::IN) {
                foreach ($value as $propertyName => $operand) {
                    // The operand is a list of integers: a comma-separated string,
                    // an integer or an array. Placeholders like 'today' do not
                    // apply here (intExplode() would turn them into 0).
                    $operand = is_array($operand)
                        ? array_values(array_map(intval(...), $operand))
                        : GeneralUtility::intExplode(',', (string)$operand, true);
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->in($propertyName, $operand);
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::GREATER_THAN) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->greaterThan($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::LESS_THAN) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->lessThan($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::GREATER_THAN_OR_EQUALS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->greaterThanOrEqual($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string)$key) === self::LESS_THAN_OR_EQUALS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->lessThanOrEqual($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            }
        }

        return $constrains;
    }

    /**
     * Replaces temporal placeholders (e.g. 'today') by a timestamp.
     * Operands which are not strings (e.g. the integers of the 'in'
     * constraint) are returned unchanged.
     *
     * @param mixed $operand
     * @return mixed
     */
    private function replaceOperandPlaceholder($operand)
    {
        if (!is_string($operand)) {
            return $operand;
        }
        $lowerCaseOperand = strtolower($operand);
        if (in_array($lowerCaseOperand, static::TEMPORAL_OPERANDS)) {
            $timeZone = new \DateTimeZone(date_default_timezone_get());
            $dateTime = new \DateTime($lowerCaseOperand, $timeZone);
            $operand = $dateTime->getTimestamp();
        }

        return $operand;
    }
}
