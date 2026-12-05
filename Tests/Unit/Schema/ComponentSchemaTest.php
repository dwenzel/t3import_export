<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Schema;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use Opis\JsonSchema\CompliantValidator;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The JSON schemas of the components of the extension in
 * Resources/Private/Schema: one closed and one base schema per identifier
 * of the extension, valid JSON Schema 2020-12, with the conventions of the
 * schemas of the core.
 */
class ComponentSchemaTest extends TestCase
{
    public const string SCHEMA_DIRECTORY = __DIR__ . '/../../../Resources/Private/Schema';
    private const string CLASSES_DIRECTORY = __DIR__ . '/../../../Classes';
    private const string META_SCHEMA_DIRECTORY = __DIR__ . '/../Fixtures/Schema/json-schema-2020-12';
    private const string META_SCHEMA_ID = 'https://json-schema.org/draft/2020-12/';
    private const string COMPONENT_ID_PREFIX = ComponentSchemaRegistry::COMPONENT_ID_PREFIX;
    private const string BASE_SUFFIX = ComponentSchemaRegistry::BASE_SUFFIX;
    private const string COMMON_ID = 'urn:cpsit:t3import-export:common:v1';

    /**
     * Keywords of JSON Schema 2020-12 used in the schemas: those of the core
     * and `deprecated`. `dependentSchemas` is not used (core #203).
     */
    private const array KEYWORDS = [
        '$schema', '$id', '$ref', '$defs', '$comment',
        'title', 'description', 'default', 'examples', 'deprecated',
        'type', 'enum', 'const',
        'properties', 'patternProperties', 'additionalProperties', 'unevaluatedProperties', 'propertyNames', 'required',
        'minProperties', 'maxProperties',
        'items', 'contains', 'minItems', 'maxItems', 'uniqueItems',
        'minLength', 'maxLength', 'pattern',
        'minimum', 'maximum',
        'allOf', 'anyOf', 'oneOf', 'not', 'if', 'then', 'else',
    ];

    /**
     * Keywords whose value is a map of names to schemas
     */
    private const array SCHEMA_MAPS = ['properties', 'patternProperties', '$defs'];

    /**
     * Keywords whose value is not a schema
     */
    private const array VALUES = ['default', 'examples', 'enum', 'const', 'required', 'type', 'deprecated'];

    private static ?Validator $validator = null;

    /**
     * @var array<string, class-string>|null
     */
    private static ?array $components = null;

    /**
     * @return iterable<string, array{string}>
     */
    public static function schemaFileProvider(): iterable
    {
        foreach (self::schemaFiles() as $file) {
            yield basename($file) => [$file];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function componentProvider(): iterable
    {
        foreach (array_keys(self::components()) as $identifier) {
            yield $identifier => [$identifier];
        }
    }

    #[Test]
    public function extensionHasTheAttributedComponents(): void
    {
        self::assertCount(22, self::components());
    }

    #[Test]
    #[DataProvider('schemaFileProvider')]
    public function schemaIsValidAgainstTheMetaSchema(string $file): void
    {
        $schema = self::readJson($file);

        self::assertValid(self::validator()->validate($schema, self::META_SCHEMA_ID . 'schema'), basename($file));
        self::assertSame('https://json-schema.org/draft/2020-12/schema', $schema->{'$schema'} ?? null);
    }

    #[Test]
    #[DataProvider('schemaFileProvider')]
    public function schemaUsesOnlyKnownKeywords(string $file): void
    {
        self::assertSame([], self::unknownKeywords(self::readJson($file), '#'));
    }

    #[Test]
    #[DataProvider('schemaFileProvider')]
    public function referencesResolve(string $file): void
    {
        $schema = self::readJson($file);
        $id = $schema->{'$id'};
        self::assertIsString($id);

        foreach (self::references($schema) as $reference) {
            [$documentId, $pointer] = array_pad(explode('#', $reference, 2), 2, '');
            $document = $documentId === '' ? $schema : self::schemasById()[$documentId] ?? null;
            self::assertNotNull($document, sprintf('%s: no schema with $id "%s"', $id, $documentId));
            self::assertTrue(self::pointerExists($document, $pointer), sprintf('%s: "%s" does not resolve', $id, $reference));
        }
    }

    #[Test]
    #[DataProvider('componentProvider')]
    public function attributedComponentHasAClosedAndABaseSchema(string $identifier): void
    {
        foreach (['', self::BASE_SUFFIX] as $suffix) {
            self::assertFileExists(
                self::SCHEMA_DIRECTORY . '/components/' . $identifier . $suffix . '.json',
                sprintf('#[AsComponent(\'%s\')] on %s has no schema', $identifier, self::components()[$identifier])
            );
        }
    }

    #[Test]
    #[DataProvider('schemaFileProvider')]
    public function schemaBelongsToAnAttributedComponent(string $file): void
    {
        $name = substr($file, strlen(self::SCHEMA_DIRECTORY) + 1, -5);
        if ($name === 'common.v1') {
            self::assertSame(self::COMMON_ID, self::readJson($file)->{'$id'});
            return;
        }
        self::assertStringStartsWith('components/', $name, 'schema outside of components/');
        $name = substr($name, strlen('components/'));
        $identifier = str_ends_with($name, self::BASE_SUFFIX) ? substr($name, 0, -strlen(self::BASE_SUFFIX)) : $name;

        self::assertArrayHasKey($identifier, self::components(), sprintf('no class of the extension with #[AsComponent(\'%s\')]', $identifier));
    }

    #[Test]
    #[DataProvider('componentProvider')]
    public function closedSchemaReferencesTheBaseSchemaAndAllowsNoOtherProperties(string $identifier): void
    {
        $closed = self::readJson(self::SCHEMA_DIRECTORY . '/components/' . $identifier . '.json');
        $base = self::baseSchema($identifier);

        self::assertSame(self::COMPONENT_ID_PREFIX . $identifier, $closed->{'$id'});
        self::assertSame(self::COMPONENT_ID_PREFIX . $identifier . self::BASE_SUFFIX, $base->{'$id'});
        self::assertSame($base->{'$id'}, $closed->{'$ref'});
        self::assertFalse($closed->unevaluatedProperties);
        self::assertSame($base->title, $closed->title);
        self::assertSame(
            ['$schema', '$id', 'title', 'description', '$ref', 'unevaluatedProperties'],
            array_keys(get_object_vars($closed))
        );
        self::assertSame('object', $base->type);
        self::assertObjectNotHasProperty('additionalProperties', $base);
        self::assertObjectNotHasProperty('unevaluatedProperties', $base);
        self::assertIsString($base->description);
        self::assertStringContainsString('`' . self::components()[$identifier] . '`', $base->description);
    }

    /**
     * Sources and targets have no `disable`; the other components read it
     * from `config` (`DisableableTrait`).
     */
    #[Test]
    #[DataProvider('componentProvider')]
    public function disableIsAnOptionOfAllComponentsButSourcesAndTargets(string $identifier): void
    {
        $properties = self::baseSchema($identifier)->properties;
        $isSourceOrTarget = str_starts_with($identifier, 'source.') || str_starts_with($identifier, 'target.');

        self::assertSame(!$isSourceOrTarget, isset($properties->disable));
        if (!$isSourceOrTarget) {
            self::assertSame('urn:cpsit:import-export:common:v1#/$defs/disable', $properties->disable->{'$ref'});
        }
    }

    #[Test]
    #[DataProvider('componentProvider')]
    public function deprecatedOptionsAreDescribed(string $identifier): void
    {
        foreach (get_object_vars(self::baseSchema($identifier)->properties) as $name => $option) {
            if (($option->deprecated ?? false) === true) {
                self::assertIsString($option->description ?? null, $identifier . ': ' . $name);
                self::assertMatchesRegularExpression('/deprecated|no effect/i', $option->description, $identifier . ': ' . $name);
            }
        }
    }

    #[Test]
    #[DataProvider('componentProvider')]
    public function examplesAreValid(string $identifier): void
    {
        $examples = self::baseSchema($identifier)->examples ?? [];
        self::assertIsArray($examples);
        self::assertNotEmpty($examples);

        foreach ($examples as $example) {
            self::assertValid(self::validator()->validate($example, self::COMPONENT_ID_PREFIX . $identifier), $identifier);
        }
    }

    #[Test]
    #[DataProvider('componentProvider')]
    public function unknownOptionIsRejectedByTheClosedSchemaOnly(string $identifier): void
    {
        $examples = self::baseSchema($identifier)->examples ?? [];
        self::assertIsArray($examples);
        $configuration = clone $examples[0];
        $configuration->unknownOption = 1;

        self::assertFalse(self::validator()->validate($configuration, self::COMPONENT_ID_PREFIX . $identifier)->isValid());
        self::assertValid(
            self::validator()->validate($configuration, self::COMPONENT_ID_PREFIX . $identifier . self::BASE_SUFFIX),
            $identifier
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidConfigurationProvider(): iterable
    {
        $cases = [
            'initializer.delete-from-table@1' => [
                'without where' => '{"table": "pages"}',
                'empty where' => '{"table": "pages", "where": " "}',
                'invalid table' => '{"table": "pages; drop", "where": "1=1"}',
            ],
            'initializer.insert-multiple@1' => [
                'fields as list' => '{"table": "pages", "fields": ["uid"], "rows": ["1"]}',
                'row not a string' => '{"table": "pages", "fields": "uid", "rows": [1]}',
            ],
            'initializer.truncate-tables@1' => [
                'empty tables' => '{"tables": ""}',
                'tables as list' => '{"tables": ["pages"]}',
            ],
            'initializer.update-table@1' => [
                'empty setFields' => '{"table": "pages", "where": "pid = 1", "setFields": {}}',
                'unknown type' => '{"table": "pages", "where": "pid = 1", "setFields": {"hidden": 1}, "types": {"hidden": "integer"}}',
            ],
            'processor.file-resource@1' => [
                'without storageId' => '{"sourceField": "a", "targetField": "b", "targetDirectoryPath": "x/"}',
                'storageId not a number' => '{"sourceField": "a", "targetField": "b", "storageId": "one", "targetDirectoryPath": "x/"}',
            ],
            'processor.upload-file@1' => [
                'empty separator' => '{"sourceField": "a", "targetField": "b", "storageId": 1, "targetDirectoryPath": "x/", "separator": ""}',
            ],
            'processor.lookup-db@1' => [
                'without table' => '{"targetField": "a", "select": {"fields": "uid"}}',
                'unknown key in select' => '{"targetField": "a", "select": {"table": "pages", "from": "pages"}}',
                'unknown constraint' => '{"targetField": "a", "select": {"table": "pages", "where": {"NOT": {"condition": "1=1"}}}}',
                'mapping without mapTo' => '{"targetField": "a", "select": {"table": "pages"}, "fields": {"uid": {}}}',
            ],
            'converter.domain-object@1' => [
                'without targetClass' => '{"allowAllProperties": 1}',
                'children without maxItems' => '{"targetClass": "A\\\\B", "properties": {"items": {"children": {"allowAllProperties": 1}}}}',
                'unknown mapping option' => '{"targetClass": "A\\\\B", "properties": {"items": {"allowAll": 1}}}',
            ],
            'converter.xml-stream@1' => [
                'invalid class name' => '{"targetClass": "not a class"}',
            ],
            'post-processor.file-reference@1' => [
                'targetPage not a number' => '{"sourceField": "a", "targetField": "b", "targetPage": "home"}',
            ],
            'post-processor.recreate-slug@1' => [
                'slugField not a column' => '{"slugField": "a-b"}',
            ],
            'post-processor.set-hidden-properties@1' => [
                'empty field value' => '{"fields": {"languageUid": 0}}',
                'children not a map' => '{"fields": {"languageUid": 1}, "children": "performances"}',
            ],
            'post-processor.l10n-parent@1' => [
                'without identityField' => '{"subject": {"parentField": "a"}, "parent": {"table": "pages", "matchField": "b"}}',
                'empty prefix' => '{"subject": {"parentField": "a"}, "parent": {"table": "pages", "matchField": "b", "identityField": "uid", "prefix": ""}}',
            ],
            'post-processor.translate-object@1' => [
                'without language' => '{"parentField": "a"}',
            ],
            'finisher.clear-cache@1' => [
                'pages with words' => '{"pages": "home"}',
                'pages as integer' => '{"pages": 5}',
                'pages of a class as integer' => '{"classes": {"A\\\\B": {"pages": 5}}}',
                'unknown option of a class' => '{"classes": {"A\\\\B": {"flush": 1}}}',
            ],
            'finisher.move-file@1' => [
                'without source' => '{"target": {"name": "a.xml"}}',
                'unknown conflictMode' => '{"source": {"name": "a.xml"}, "target": {"name": "b.xml", "conflictMode": "replace"}}',
            ],
            'finisher.write-file@1' => [
                'without name' => '{"target": {"directory": "a"}}',
                'unknown conflictMode' => '{"target": {"name": "b.xml", "conflictMode": "overrideExistingFile"}}',
                'nested null' => '{"target": {"name": "b.xml", "storage": null}}',
            ],
            'source.extbase-repository@1' => [
                'without class' => '{"limit": 10}',
                'unknown operator' => '{"class": "A\\\\B", "constraints": {"between": {"a": "1"}}}',
                'storagePids as integer' => '{"class": "A\\\\B", "storagePids": 12}',
                'placeholder in in' => '{"class": "A\\\\B", "constraints": {"in": {"uid": "today"}}}',
                'empty list in in' => '{"class": "A\\\\B", "constraints": {"in": {"uid": []}}}',
                'float operand' => '{"class": "A\\\\B", "constraints": {"equals": {"pid": 1.5}}}',
            ],
            'target.extbase-repository@1' => [
                'without targetClass' => '{}',
            ],
            'target.file-stream@1' => [
                'flush false' => '{"flush": false}',
            ],
            'target.xml-stream@1' => [
                'unknown output' => '{"output": "stdout"}',
                'number as attribute' => '{"rootAttributes": {"version": 1.0}}',
            ],
        ];
        foreach ($cases as $identifier => $configurations) {
            foreach ($configurations as $name => $configuration) {
                yield $identifier . ': ' . $name => [$identifier, $configuration];
            }
        }
    }

    #[Test]
    #[DataProvider('invalidConfigurationProvider')]
    public function invalidConfigurationIsRejected(string $identifier, string $configuration): void
    {
        $data = json_decode($configuration, false, 512, JSON_THROW_ON_ERROR);
        self::assertIsObject($data);

        self::assertFalse(self::validator()->validate($data, self::COMPONENT_ID_PREFIX . $identifier)->isValid());
        self::assertFalse(self::validator()->validate($data, self::COMPONENT_ID_PREFIX . $identifier . self::BASE_SUFFIX)->isValid());
    }

    /**
     * The registry of the core maps the files of the directory to the
     * identifiers by their `$id`, without further registration.
     */
    #[Test]
    #[DataProvider('componentProvider')]
    public function registryOfTheCoreFindsTheSchema(string $identifier): void
    {
        $registry = new ComponentSchemaRegistry();
        $registry->addDirectory(self::SCHEMA_DIRECTORY);

        self::assertSame(self::COMPONENT_ID_PREFIX . $identifier, $registry->schemaIdOf($identifier));
    }

    /**
     * The `$id`s of the extension are those of the core scheme. The schemas
     * of the core must not contain one of them; a component that moves into
     * the core takes its schema with it, and the extension removes its own.
     */
    #[Test]
    public function schemasOfTheCoreHaveNoIdOfTheExtension(): void
    {
        $extensionIds = [];
        foreach (self::schemaFiles() as $file) {
            $extensionIds[] = (string)self::readJson($file)->{'$id'};
        }

        self::assertSame([], array_values(array_intersect($extensionIds, array_keys((new ComponentSchemaRegistry())->getFiles()))));
        foreach (array_keys(self::components()) as $identifier) {
            self::assertNull((new ComponentSchemaRegistry())->schemaIdOf($identifier), $identifier);
        }
    }

    private static function assertValid(ValidationResult $result, string $message): void
    {
        $error = $result->error();
        self::assertTrue(
            $error === null,
            $message . ': ' . ($error === null ? '' : json_encode((new ErrorFormatter())->format($error), JSON_UNESCAPED_SLASHES))
        );
    }

    private static function validator(): Validator
    {
        if (self::$validator !== null) {
            return self::$validator;
        }
        // The compliant validator does not insert defaults into the data,
        // where they would count as unevaluated properties.
        $validator = new CompliantValidator();
        $validator->setMaxErrors(5);
        $resolver = $validator->resolver();
        self::assertNotNull($resolver);
        foreach (['schema', 'meta/core', 'meta/applicator', 'meta/unevaluated', 'meta/validation', 'meta/meta-data', 'meta/format-annotation', 'meta/content'] as $name) {
            $resolver->registerFile(self::META_SCHEMA_ID . $name, self::META_SCHEMA_DIRECTORY . '/' . $name . '.json');
        }
        foreach (self::schemasById() as $id => $schema) {
            $resolver->registerRaw($schema, $id);
        }

        return self::$validator = $validator;
    }

    /**
     * Identifiers declared with `#[AsComponent]` on the classes of the
     * extension, and their classes
     *
     * @return array<string, class-string>
     */
    public static function components(): array
    {
        if (self::$components !== null) {
            return self::$components;
        }
        $components = [];
        $directory = realpath(self::CLASSES_DIRECTORY);
        self::assertIsString($directory);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php'
                || !str_contains((string)file_get_contents($file->getPathname()), '#[AsComponent(')) {
                continue;
            }
            $className = 'CPSIT\\T3importExport\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($directory) + 1, -4));
            self::assertTrue(class_exists($className), $className);
            foreach ((new \ReflectionClass($className))->getAttributes(AsComponent::class) as $attribute) {
                $identifier = $attribute->newInstance()->identifier;
                self::assertArrayNotHasKey($identifier, $components, 'duplicate identifier ' . $identifier);
                $components[$identifier] = $className;
            }
        }
        ksort($components);

        return self::$components = $components;
    }

    /**
     * @return list<string>
     */
    private static function schemaFiles(): array
    {
        $files = array_merge(
            glob(self::SCHEMA_DIRECTORY . '/*.json') ?: [],
            glob(self::SCHEMA_DIRECTORY . '/components/*.json') ?: []
        );
        sort($files);

        return $files;
    }

    /**
     * The schemas of the extension and of the core
     *
     * @return array<string, object>
     */
    private static function schemasById(): array
    {
        $schemas = [];
        $files = array_merge((new ComponentSchemaRegistry())->getFiles(), self::schemaFiles());
        foreach ($files as $file) {
            $schema = self::readJson($file);
            $schemas[(string)$schema->{'$id'}] = $schema;
        }

        return $schemas;
    }

    private static function baseSchema(string $identifier): object
    {
        return self::readJson(self::SCHEMA_DIRECTORY . '/components/' . $identifier . self::BASE_SUFFIX . '.json');
    }

    private static function readJson(string $file): object
    {
        $data = json_decode((string)file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        self::assertIsObject($data, $file);

        return $data;
    }

    /**
     * @return list<string> JSON pointers of keywords that are not in KEYWORDS
     */
    private static function unknownKeywords(mixed $schema, string $path): array
    {
        if (is_bool($schema)) {
            return [];
        }
        if (!is_object($schema)) {
            return [$path];
        }
        $unknown = [];
        foreach (get_object_vars($schema) as $keyword => $value) {
            $keywordPath = $path . '/' . $keyword;
            if (!in_array($keyword, self::KEYWORDS, true)) {
                $unknown[] = $keywordPath;
                continue;
            }
            if (in_array($keyword, self::VALUES, true) || !is_object($value) && !is_array($value)) {
                continue;
            }
            if (in_array($keyword, self::SCHEMA_MAPS, true)) {
                foreach (get_object_vars($value) as $name => $subschema) {
                    array_push($unknown, ...self::unknownKeywords($subschema, $keywordPath . '/' . $name));
                }
                continue;
            }
            if (is_array($value)) {
                foreach ($value as $index => $subschema) {
                    array_push($unknown, ...self::unknownKeywords($subschema, $keywordPath . '/' . $index));
                }
                continue;
            }
            array_push($unknown, ...self::unknownKeywords($value, $keywordPath));
        }

        return $unknown;
    }

    /**
     * @return list<string> values of all `$ref` keywords
     */
    private static function references(mixed $schema): array
    {
        if (!is_object($schema) && !is_array($schema)) {
            return [];
        }
        $references = [];
        foreach ((array)$schema as $key => $value) {
            if ($key === '$ref' && is_string($value)) {
                $references[] = $value;
                continue;
            }
            if ($key !== 'examples' && $key !== 'default') {
                array_push($references, ...self::references($value));
            }
        }

        return $references;
    }

    private static function pointerExists(object $document, string $pointer): bool
    {
        $node = $document;
        foreach (array_filter(explode('/', $pointer), static fn(string $part): bool => $part !== '') as $part) {
            $part = str_replace(['~1', '~0'], ['/', '~'], $part);
            if (!is_object($node) || !property_exists($node, $part)) {
                return false;
            }
            $node = $node->{$part};
        }

        return true;
    }
}
