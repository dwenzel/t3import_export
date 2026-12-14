<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Security;

/**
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
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapFactory;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Reflection\ReflectionService;

/**
 * Checks the tables of Extbase domain objects with TableAccessCheck: the
 * table a class is mapped to, the tables of the objects related to an
 * object and the tables on a property path.
 */
final class DomainObjectTableCheck
{
    public const int ERROR_CLASS_NOT_RESOLVED = 1795400356;
    private const int MAX_ARRAY_DEPTH = 64;

    private ?DataMapFactory $dataMapFactory;
    private ?ReflectionService $reflectionService;
    private TableAccessCheck $tableAccessCheck;

    public function __construct(
        ?DataMapFactory $dataMapFactory = null,
        ?ReflectionService $reflectionService = null,
        ?TableAccessCheck $tableAccessCheck = null
    ) {
        $this->dataMapFactory = $dataMapFactory;
        $this->reflectionService = $reflectionService;
        $this->tableAccessCheck = $tableAccessCheck ?? new TableAccessCheck();
    }

    /**
     * Classes whose relations were checked
     *
     * @var array<string, true>
     */
    private array $checkedClasses = [];

    /**
     * Checks the table of the class and the tables of all relations which
     * can be reached from it (child tables and MM tables of the column maps,
     * recursively over the related domain classes), loaded or not: a lazy
     * relation can be loaded later, e.g. by an expression
     *
     * @throws InvalidConfigurationException if the class does not exist or a table is protected
     */
    public function assertClassAllowed(string $className): void
    {
        $className = $this->resolveClassName($className);
        $this->tableAccessCheck->assertAllowed($this->getTableName($className));
        $this->assertRelationsAllowed($className);
    }

    /**
     * @param class-string $className
     * @throws InvalidConfigurationException
     */
    private function assertRelationsAllowed(string $className): void
    {
        $pending = [$className];
        $visited = [];
        while ($pending !== []) {
            $currentClass = array_pop($pending);
            if (isset($this->checkedClasses[$currentClass]) || isset($visited[$currentClass])) {
                continue;
            }
            $visited[$currentClass] = true;
            // plain classes have no mapping; the types of their properties are checked
            $dataMap = null;
            if (is_a($currentClass, DomainObjectInterface::class, true)) {
                $dataMap = $this->getDataMapFactory()->buildDataMap($currentClass);
                $this->tableAccessCheck->assertAllowed((string)$dataMap->getTableName());
            }
            try {
                $propertyNames = array_keys($this->getReflectionService()->getClassSchema($currentClass)->getProperties());
            } catch (\Throwable) {
                // a class which cannot be reflected (unknown types)
                $propertyNames = [];
            }
            foreach ($propertyNames as $propertyName) {
                $columnMap = $dataMap?->getColumnMap((string)$propertyName);
                if ($columnMap !== null) {
                    foreach ([$columnMap->getChildTableName(), $columnMap->getRelationTableName()] as $tableName) {
                        if (is_string($tableName) && $tableName !== '') {
                            $this->tableAccessCheck->assertAllowed($tableName);
                        }
                    }
                }
                $relatedClass = $this->getPropertyClassName($currentClass, (string)$propertyName);
                if ($relatedClass !== null && !(new \ReflectionClass($relatedClass))->isInternal()) {
                    $pending[] = $relatedClass;
                }
            }
        }
        // only classes whose relations were all checked without a refusal
        $this->checkedClasses += $visited;
    }

    /**
     * Checks the entity class of DataSourceDynamicRepository and the model of
     * the repository which is derived from it (`\Model\` replaced by
     * `\Repository\`, suffix `Repository`)
     *
     * @throws InvalidConfigurationException
     */
    public function assertDynamicRepositorySourceAllowed(string $entityClassName): void
    {
        $this->assertClassAllowed($entityClassName);
        $repositoryClassName = str_replace('\\Model\\', '\\Repository\\', $entityClassName . 'Repository');
        if (class_exists($repositoryClassName)) {
            $this->assertRepositoryAllowed($repositoryClassName);
        }
    }

    /**
     * Checks the model of a repository class (the object type of the repository)
     *
     * @throws InvalidConfigurationException
     */
    public function assertRepositoryAllowed(string $repositoryClassName): void
    {
        $this->assertClassAllowed(
            ClassNamingUtility::translateRepositoryNameToModelName($this->resolveClassName($repositoryClassName))
        );
    }

    /**
     * @return class-string the name of the class as declared
     * @throws InvalidConfigurationException if the class does not exist
     */
    private function resolveClassName(string $className): string
    {
        if (!class_exists($className)) {
            throw new InvalidConfigurationException(
                sprintf('The class "%s" cannot be resolved; its table cannot be checked.', $className),
                self::ERROR_CLASS_NOT_RESOLVED
            );
        }

        return (new \ReflectionClass($className))->getName();
    }

    /**
     * Checks the object and all domain objects reachable from it: properties
     * of domain objects, object storages and arrays. Objects which are not
     * loaded yet (lazy loading proxies and object storages) and other
     * objects are skipped; the declared types of their classes are checked
     * by assertClassAllowed().
     *
     * @throws InvalidConfigurationException if one of the objects is mapped to a protected table
     */
    public function assertObjectAllowed(mixed $value): void
    {
        $visited = new \SplObjectStorage();
        // value and depth of nested arrays
        $pending = [[$value, 0]];
        while ($pending !== []) {
            [$current, $arrayDepth] = array_pop($pending);
            if (is_array($current)) {
                if ($arrayDepth >= self::MAX_ARRAY_DEPTH) {
                    // fail closed (an array can refer to itself)
                    throw new InvalidConfigurationException(
                        sprintf('Arrays nested deeper than %d levels cannot be checked for protected tables.', self::MAX_ARRAY_DEPTH),
                        TableAccessCheck::ERROR_TABLE_DENIED
                    );
                }
                foreach ($current as $item) {
                    $pending[] = [$item, $arrayDepth + 1];
                }
                continue;
            }
            // not loaded yet: skipped; assertClassAllowed() of the domain object
            // holding it has checked the tables of all its relations
            if (!is_object($current) || $visited->contains($current) || $current instanceof LazyLoadingProxy) {
                continue;
            }
            $visited->attach($current);
            if ($current instanceof LazyObjectStorage && !$current->isInitialized()) {
                continue;
            }
            if ($current instanceof ObjectStorage) {
                foreach ($current->toArray() as $item) {
                    $pending[] = [$item, 0];
                }
                continue;
            }
            if ($current instanceof DomainObjectInterface) {
                $this->assertClassAllowed($current::class);
                foreach ($current->_getProperties() as $property) {
                    $pending[] = [$property, 0];
                }
                continue;
            }
            // other objects (for example FAL objects) are not walked: they can
            // reach services; assertClassAllowed() checks the declared types
        }
    }

    /**
     * Checks the tables on a property path (`author.groups.title`) of a
     * class: the table of the class and the tables of the related objects
     *
     * @throws InvalidConfigurationException if a table on the path is protected
     */
    public function assertPropertyPathAllowed(string $className, string $propertyPath): void
    {
        $currentClass = $className;
        foreach (explode('.', $propertyPath) as $propertyName) {
            if ($currentClass === null || !class_exists($currentClass)) {
                return;
            }
            $dataMap = $this->getDataMapFactory()->buildDataMap($currentClass);
            $this->tableAccessCheck->assertAllowed((string)$dataMap->getTableName());
            $columnMap = $dataMap->getColumnMap($propertyName);
            $childTableName = $columnMap?->getChildTableName();
            if (is_string($childTableName) && $childTableName !== '') {
                $this->tableAccessCheck->assertAllowed($childTableName);
            }
            $currentClass = $this->getPropertyClassName($currentClass, $propertyName);
        }
    }

    private function getTableName(string $className): string
    {
        return (string)$this->getDataMapFactory()->buildDataMap($className)->getTableName();
    }

    /**
     * @return class-string|null the class of the property or of the elements of a collection
     */
    private function getPropertyClassName(string $className, string $propertyName): ?string
    {
        try {
            return $this->findPropertyClassName($className, $propertyName);
        } catch (\Throwable) {
            // the type is unknown
            return null;
        }
    }

    private function findPropertyClassName(string $className, string $propertyName): ?string
    {
        $classSchema = $this->getReflectionService()->getClassSchema($className);
        if (!$classSchema->hasProperty($propertyName)) {
            return null;
        }
        $type = $classSchema->getProperty($propertyName)->getPrimaryType();
        if ($type === null) {
            return null;
        }
        if ($type->isCollection() && $type->getCollectionValueTypes() !== []) {
            $type = $type->getCollectionValueTypes()[0];
        }
        $propertyClassName = $type->getClassName();

        return is_string($propertyClassName) && class_exists($propertyClassName) ? $propertyClassName : null;
    }

    private function getDataMapFactory(): DataMapFactory
    {
        return $this->dataMapFactory ??= GeneralUtility::makeInstance(DataMapFactory::class);
    }

    private function getReflectionService(): ReflectionService
    {
        return $this->reflectionService ??= GeneralUtility::makeInstance(ReflectionService::class);
    }
}
