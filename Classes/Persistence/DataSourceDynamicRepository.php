<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Persistence;

use CPSIT\ImportExportCore\ConfigurableInterface;
use CPSIT\ImportExportCore\ConfigurableTrait;
use CPSIT\ImportExportCore\Exception\MissingClassException;
use CPSIT\ImportExportCore\Persistence\DataSourceInterface;
use CPSIT\T3importExport\Security\DomainObjectTableCheck;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Qom\ComparisonInterface;
use TYPO3\CMS\Extbase\Persistence\QueryInterface;
use TYPO3\CMS\Extbase\Persistence\QueryResultInterface;
use TYPO3\CMS\Extbase\Persistence\Repository;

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
        $domainObjectTableCheck = GeneralUtility::makeInstance(DomainObjectTableCheck::class);
        $domainObjectTableCheck->assertDynamicRepositorySourceAllowed((string)$class);
        foreach ($this->getConstraintPropertyPaths($configuration['constraints'] ?? []) as $propertyPath) {
            $domainObjectTableCheck->assertPropertyPathAllowed((string)$class, $propertyPath);
        }
        $repository = $this->getRepositoryFromEntityClass($class);
        // the model of the repository which was found
        $domainObjectTableCheck->assertRepositoryAllowed($repository::class);

        $result = $this->fetchResultWithRepository($repository, $configuration);
        // loaded related objects must not be mapped to a protected table
        foreach ($result as $object) {
            $domainObjectTableCheck->assertObjectAllowed($object);
        }

        return $result;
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
                if (!empty($subConstrains)) {
                    $constrains[] = $query->logicalAnd(...$subConstrains);
                }
            } elseif (strtolower((string)$key) === self::LOGICAL_OR) {
                $subConstrains = $this->generateConstrainForQuery($query, $config[$key], $negative);
                if (!empty($subConstrains)) {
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
     * Property paths of the constraints (keys of the criteria)
     *
     * @return list<string>
     */
    private function getConstraintPropertyPaths(mixed $constraints): array
    {
        if (!is_array($constraints)) {
            return [];
        }
        $criteria = [
            self::EQUALS, self::LIKE, self::CONTAINS, self::IN, self::GREATER_THAN, self::LESS_THAN,
            self::GREATER_THAN_OR_EQUALS, self::LESS_THAN_OR_EQUALS,
        ];
        $paths = [];
        foreach ($constraints as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if (in_array(strtolower((string)$key), $criteria, true)) {
                foreach (array_keys($value) as $propertyPath) {
                    $paths[] = (string)$propertyPath;
                }
                continue;
            }
            $paths = [...$paths, ...$this->getConstraintPropertyPaths($value)];
        }

        return $paths;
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
