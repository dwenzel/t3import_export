<?php

namespace CPSIT\T3importExport\Persistence;

use CPSIT\T3importExport\ConfigurableInterface;
use CPSIT\T3importExport\ConfigurableTrait;
use CPSIT\T3importExport\InvalidConfigurationException;
use CPSIT\T3importExport\Security\TableAccessCheck;
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use CPSIT\T3importExport\MissingClassException;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\ComparisonInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;
use TYPO3\CMS\Extbase\Persistence\RepositoryInterface;

class DataSourceDynamicRepository implements DataSourceInterface, ConfigurableInterface
{
    use ConfigurableTrait;

    final public const LOGICAL_AND = 'and';
    final public const LOGICAL_OR = 'or';
    final public const LOGICAL_NOT = 'not';

    final public const GREATER_THAN = 'greaterthan';
    final public const LESS_THAN = 'lessthan';

    final public const GREATER_THAN_OR_EQUALS = 'greaterthanorequals';
    final public const LESS_THAN_OR_EQUALS = 'lessthanorequals';

    final public const LIKE = 'like';
    final public const EQUALS = 'equals';
    final public const CONTAINS = 'contains';
    final public const IN = 'in';

    final public const OPERAND_NOW = 'now';
    final public const OPERAND_YESTERDAY = 'yesterday';
    final public const OPERAND_TODAY = 'today';
    final public const OPERAND_TOMORROW = 'tomorrow';

    /**
     * temporal operands
     */
    final public const TEMPORAL_OPERANDS = [
        self::OPERAND_NOW, self::OPERAND_YESTERDAY, self::OPERAND_TODAY, self::OPERAND_TOMORROW
    ];

    /**
     * Tells if a given configuration is valid
     *
     * @param array $configuration
     * @return bool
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
    public function getRecords(array $configuration)
    {
        $class = $configuration['class'];
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        $modelClass = $tableAccessCheck->assertRepositoryEntityClassAllowed((string)$class);
        $this->assertConstraintPathsAllowed($modelClass, $configuration['constraints'] ?? []);
        $repository = $this->getRepositoryFromEntityClass($class);
        // the repository which was created decides which table is read;
        // repositories without a model are refused
        $tableAccessCheck->assertClassAllowed(
            ClassNamingUtility::translateRepositoryNameToModelName($repository::class)
        );

        $result = $this->fetchResultWithRepository($repository, $configuration);
        foreach ($result as $object) {
            if (is_object($object)) {
                $tableAccessCheck->assertDomainObjectGraphAllowed($object);
            }
        }

        return $result;
    }

    /**
     * Refuses property paths of the constraints (e.g. `author.usergroup`)
     * which lead to a protected table (@see TableAccessCheck)
     *
     * @throws InvalidConfigurationException
     */
    private function assertConstraintPathsAllowed(string $className, mixed $constraints): void
    {
        if (!is_array($constraints)) {
            return;
        }
        $logical = [self::LOGICAL_AND, self::LOGICAL_OR, self::LOGICAL_NOT];
        foreach ($constraints as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if (in_array(strtolower((string)$key), $logical, true)) {
                $this->assertConstraintPathsAllowed($className, $value);
                continue;
            }
            foreach (array_keys($value) as $propertyPath) {
                GeneralUtility::makeInstance(TableAccessCheck::class)
                    ->assertPropertyPathAllowed($className, (string)$propertyPath);
            }
        }
    }

    /**
     * @param $entityClassName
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
     * @param $entityClassName
     * @return Repository object
     * @throws MissingClassException
     */
    private function findRepositoryByManipulateEntityName($entityClassName)
    {
        $entityClassName .= 'Repository';
        $entityRepositoryName = str_replace('\\Model\\', '\\Repository\\', $entityClassName);

        if (!class_exists($entityRepositoryName)
            || !is_a($entityRepositoryName, RepositoryInterface::class, true)
        ) {
            throw new MissingClassException('Repository: ' . $entityRepositoryName . ' could not be resolved');
        }

        // Repositories are singletons, which TYPO3 makes public services:
        // makeInstance() takes them from the container with their dependencies
        return GeneralUtility::makeInstance($entityRepositoryName);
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
                $query->getQuerySettings()->setRespectSysLanguage(false);
                $query->getQuerySettings()->setLanguageUid($langUid);

                return;
            }
        }
        $query->getQuerySettings()->setRespectSysLanguage(true);
    }

    /**
     * @param QueryInterface $query
     * @param $config
     *
     * @return array
     */
    private function generateConstrainForQuery($query, $config, $negative = false)
    {
        $constrains = [];
        foreach ($config as $key => $value) {
            // LOGICAL CONJUNCTION
            if (strtolower((string) $key) === self::LOGICAL_AND) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], $negative);
                if (!empty($subConstrains)) {
                    $constrains[] = $query->logicalAnd(...$subConstrains);
                }
            } elseif (strtolower((string) $key) === self::LOGICAL_OR) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], $negative);
                if (!empty($subConstrains)) {
                    $constrains[] = $query->logicalOr(...$subConstrains);
                }
            } elseif (strtolower((string) $key) === self::LOGICAL_NOT) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], !$negative);
                if (!empty($subConstrains)) {
                    $constrains = array_merge($constrains, $subConstrains);
                }
            }

            // LOGICAL CRITERION
            if (strtolower((string) $key) === self::EQUALS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->equals($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::LIKE) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->like($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::CONTAINS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->contains($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::IN) {
                foreach ($value as $propertyName => $operand) {
                    $operand = GeneralUtility::intExplode(',', $operand, true);
                    $transformedOperands = [];
                    foreach ($operand as $value) {
                        $transformedOperands[] = $this->replaceOperandPlaceholder($value);
                    }
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->in($propertyName, $transformedOperands);
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::GREATER_THAN) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->greaterThan($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::LESS_THAN) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->lessThan($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::GREATER_THAN_OR_EQUALS) {
                foreach ($value as $propertyName => $operand) {
                    /** @var ComparisonInterface $constrain */
                    $constrain = $query->greaterThanOrEqual($propertyName, $this->replaceOperandPlaceholder($operand));
                    if ($negative) {
                        $constrain = $query->logicalNot($constrain);
                    }
                    $constrains[] = $constrain;
                }
            } elseif (strtolower((string) $key) === self::LESS_THAN_OR_EQUALS) {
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
     * @param string $operand
     * @return mixed
     */
    private function replaceOperandPlaceholder($operand)
    {
        $lowerCaseOperand = strtolower($operand);
        if (in_array($lowerCaseOperand, static::TEMPORAL_OPERANDS)) {
            $timeZone = new \DateTimeZone(date_default_timezone_get());
            $dateTime = new \DateTime($lowerCaseOperand, $timeZone);
            $operand = $dateTime->getTimestamp();
        }

        return $operand;
    }
}
