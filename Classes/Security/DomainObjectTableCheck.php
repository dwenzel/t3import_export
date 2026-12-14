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

use CPSIT\T3importExport\InvalidConfigurationException;
use TYPO3\CMS\Core\Utility\ClassNamingUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\DomainObjectInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyLoadingProxy;
use TYPO3\CMS\Extbase\Persistence\Generic\LazyObjectStorage;
use TYPO3\CMS\Extbase\Persistence\Generic\Exception\UnexpectedTypeException;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\ColumnMap;
use TYPO3\CMS\Extbase\Persistence\Generic\Mapper\DataMapper;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

/**
 * Checks the tables which Extbase maps domain objects to (TableAccessCheck):
 * a class (with the declared types of its properties), or a domain object
 * with all related domain objects (properties, ObjectStorage, arrays). Lazy loading proxies and lazy object storages which
 * are not loaded yet are skipped.
 */
final class DomainObjectTableCheck
{
    /**
     * @var array<string, string> table names by class name
     */
    private array $tablesOfClasses = [];

    private ?DataMapper $dataMapper = null;

    /**
     * Arrays nested deeper are refused by the object graph check
     */
    private const MAXIMUM_ARRAY_DEPTH = 64;

    /**
     * @var array<string, true> classes whose relations were checked
     */
    private array $checkedRelations = [];

    /**
     * The class name is resolved first (canonical spelling, see
     * ReflectionClass::getName()).
     *
     * @param bool $mustExist if true, a class which cannot be resolved is refused;
     *   otherwise it is skipped (the property mapper reports it as before)
     * @throws InvalidConfigurationException if the class is mapped to a protected table
     */
    public function assertClassAllowed(string $className, bool $mustExist = false): void
    {
        $canonicalClassName = $this->resolveClassName($className);
        if ($canonicalClassName === null) {
            if ($mustExist) {
                throw new InvalidConfigurationException(
                    sprintf('The class "%s" cannot be resolved, so its table cannot be checked.', $className),
                    TableAccessCheck::ERROR_CLASS_NOT_RESOLVED
                );
            }
            return;
        }
        GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($this->getTableOfClass($canonicalClassName));
        $visited = [];
        $this->assertRelationsAllowed($canonicalClassName, $visited);
        // Mark the classes only after the whole walk succeeded: a class
        // left early because of a cycle is only safe if the walk of the
        // classes it leads back to succeeded, too.
        $this->checkedRelations += $visited;
    }

    private function getTableOfClass(string $className): string
    {
        if (!isset($this->tablesOfClasses[$className])) {
            $this->tablesOfClasses[$className] = (string)$this->getDataMapper()
                ->convertClassNameToTableName($className);
        }

        return $this->tablesOfClasses[$className];
    }

    /**
     * Refuses a class if a relation which can be reached from it points to a
     * protected table, loaded or not: lazy relations can be loaded later
     * (e.g. by TypoScript). For a domain object class these are the child
     * table and MM table of each column map and the table the related class
     * is mapped to. The related class is taken from the property type, so
     * relations without a child table (type group) are covered, too. The
     * properties of plain classes (e.g. a targetClass of ArrayToDomainObject)
     * are followed by their types. The walk goes on recursively over the
     * related classes.
     *
     * @param array<string, true> $visited classes of this walk, filled by reference
     * @throws InvalidConfigurationException
     */
    private function assertRelationsAllowed(string $className, array &$visited): void
    {
        if (isset($this->checkedRelations[$className]) || isset($visited[$className])) {
            return;
        }
        $visited[$className] = true;
        $tableAccessCheck = GeneralUtility::makeInstance(TableAccessCheck::class);
        $dataMap = is_a($className, DomainObjectInterface::class, true)
            ? $this->getDataMapper()->getDataMap($className)
            : null;
        foreach ($this->getPropertyNames($className) as $propertyName) {
            $tables = [];
            // a property without column map (e.g. transient) has no tables,
            // but its declared type is followed: the property mapper can build it
            $columnMap = $dataMap !== null ? $dataMap->getColumnMap($propertyName) : null;
            if ($columnMap instanceof ColumnMap) {
                $tables = [(string)$columnMap->getChildTableName(), (string)$columnMap->getRelationTableName()];
            }
            $relatedClassName = $this->getRelatedClassName($className, $propertyName);
            if ($relatedClassName !== null && is_a($relatedClassName, DomainObjectInterface::class, true)) {
                $tables[] = $this->getTableOfClass($relatedClassName);
            }
            foreach ($tables as $table) {
                if ($table !== '' && $tableAccessCheck->isDenied($table)) {
                    throw new InvalidConfigurationException(
                        sprintf(
                            'The class "%s" was refused: its property "%s" relates to the protected table "%s".',
                            $className,
                            $propertyName,
                            $table
                        ),
                        TableAccessCheck::ERROR_TABLE_DENIED
                    );
                }
            }
            if ($relatedClassName !== null) {
                $this->assertRelationsAllowed($relatedClassName, $visited);
            }
        }
    }

    /**
     * @return string|null the class (or element class) of the property type;
     *   null for scalar types, classes built into PHP and types which cannot
     *   be determined (any error of the type resolution, e.g. unusual
     *   annotations of vendor classes, is treated as an unknown type)
     */
    private function getRelatedClassName(string $className, string $propertyName): ?string
    {
        try {
            $relatedClassName = $this->resolveClassName(
                (string)$this->getDataMapper()->getType($className, $propertyName)
            );
            if ($relatedClassName === null || (new \ReflectionClass($relatedClassName))->isInternal()) {
                return null;
            }
        } catch (\Throwable $exception) {
            return null;
        }

        return $relatedClassName;
    }

    /**
     * Names of the properties of a class and its parent classes
     *
     * @return list<string>
     */
    private function getPropertyNames(string $className): array
    {
        $names = [];
        for ($class = new \ReflectionClass($className); $class !== false; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                if (!$property->isStatic() && ($property->getName()[0] ?? '_') !== '_') {
                    $names[$property->getName()] = true;
                }
            }
        }

        return array_keys($names);
    }

    /**
     * Checks the table of the model of a repository (the model name is
     * derived from the repository class name, as Extbase does)
     *
     * @throws InvalidConfigurationException if the model cannot be resolved or its table is protected
     */
    public function assertRepositoryAllowed(string $repositoryClassName): void
    {
        $canonicalClassName = $this->resolveClassName($repositoryClassName);
        if ($canonicalClassName === null) {
            throw new InvalidConfigurationException(
                sprintf('The repository "%s" cannot be resolved, so its table cannot be checked.', $repositoryClassName),
                TableAccessCheck::ERROR_CLASS_NOT_RESOLVED
            );
        }
        $this->assertClassAllowed(ClassNamingUtility::translateRepositoryNameToModelName($canonicalClassName), true);
    }

    /**
     * Checks the entity class of DataSourceDynamicRepository and the
     * repository it resolves (entity class + `Repository`, `\Model\`
     * replaced by `\Repository\`)
     *
     * @throws InvalidConfigurationException if a class cannot be resolved or a table is protected
     */
    public function assertEntityRepositoryAllowed(string $entityClassName): void
    {
        $this->assertClassAllowed($entityClassName, true);
        $repositoryClassName = str_replace('\\Model\\', '\\Repository\\', $entityClassName . 'Repository');
        if (class_exists($repositoryClassName)) {
            $this->assertRepositoryAllowed($repositoryClassName);
        }
    }

    /**
     * @return string|null the class name as declared, null if the class does not exist
     */
    private function resolveClassName(string $className): ?string
    {
        if ($className === '' || !class_exists($className)) {
            return null;
        }

        return (new \ReflectionClass($className))->getName();
    }

    /**
     * Checks the class of the object and of all related domain objects
     * (properties of domain objects, ObjectStorage, arrays). Plain objects
     * are not walked: they can lead to services (e.g. FAL objects to the
     * resource storage and the container); their classes are covered by the
     * check of the declared property types (assertClassAllowed()).
     *
     * @param mixed $value domain object, ObjectStorage or array
     * @throws InvalidConfigurationException if one of the classes is mapped to a
     *   protected table, or if arrays are nested too deeply
     */
    public function assertObjectGraphAllowed($value): void
    {
        $visited = new \SplObjectStorage();
        // pairs of value and depth of nested arrays
        $pending = [[$value, 0]];
        while ($pending !== []) {
            [$current, $depth] = array_pop($pending);
            if (is_array($current)) {
                if ($depth >= self::MAXIMUM_ARRAY_DEPTH) {
                    throw new InvalidConfigurationException(
                        sprintf('The objects were refused: arrays nested deeper than %d levels cannot be checked.', self::MAXIMUM_ARRAY_DEPTH),
                        TableAccessCheck::ERROR_TABLE_DENIED
                    );
                }
                foreach ($current as $item) {
                    $pending[] = [$item, $depth + 1];
                }
                continue;
            }
            if (!is_object($current) || $visited->contains($current)) {
                continue;
            }
            $visited->attach($current);
            if ($current instanceof LazyLoadingProxy) {
                continue;
            }
            if ($current instanceof ObjectStorage) {
                if ($current instanceof LazyObjectStorage && !$current->isInitialized()) {
                    continue;
                }
                foreach ($current->toArray() as $item) {
                    $pending[] = [$item, 0];
                }
                continue;
            }
            if (!$current instanceof DomainObjectInterface) {
                continue;
            }
            $this->assertClassAllowed(get_class($current));
            foreach ($this->getPropertyValues($current) as $propertyValue) {
                $pending[] = [$propertyValue, 0];
            }
        }
    }

    /**
     * Checks the tables on a property path of a class (e.g. `author.group.title`
     * in a constraint of an Extbase query): the table of the class and the
     * tables of the related objects of each property, by the column maps of
     * the Extbase data map.
     *
     * @throws InvalidConfigurationException if a table on the path is protected
     */
    public function assertPropertyPathAllowed(string $className, string $propertyPath): void
    {
        $currentClass = $className;
        foreach (explode('.', $propertyPath) as $propertyName) {
            if ($currentClass === '' || !class_exists($currentClass)) {
                return;
            }
            $this->assertClassAllowed($currentClass);
            $columnMap = $this->getDataMapper()->getDataMap($currentClass)->getColumnMap($propertyName);
            if ($columnMap === null) {
                return;
            }
            $childTableName = (string)$columnMap->getChildTableName();
            if ($childTableName === '') {
                return;
            }
            GeneralUtility::makeInstance(TableAccessCheck::class)->assertAllowed($childTableName);
            try {
                $currentClass = (string)$this->getDataMapper()->getType($currentClass, $propertyName);
            } catch (UnexpectedTypeException $exception) {
                return;
            }
        }
    }

    private function getDataMapper(): DataMapper
    {
        return $this->dataMapper ??= GeneralUtility::makeInstance(DataMapper::class);
    }

    /**
     * Values of all initialised properties (also private ones of parent
     * classes) which may hold domain objects
     *
     * @return list<mixed>
     */
    private function getPropertyValues(object $object): array
    {
        $values = [];
        for ($class = new \ReflectionClass($object); $class !== false; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                if ($property->isStatic() || $property->getDeclaringClass()->getName() !== $class->getName()) {
                    continue;
                }
                $property->setAccessible(true);
                if (!$property->isInitialized($object)) {
                    continue;
                }
                $value = $property->getValue($object);
                if (is_object($value) || is_array($value)) {
                    $values[] = $value;
                }
            }
        }

        return $values;
    }
}
