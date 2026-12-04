<?php

declare(strict_types=1);

namespace CPSIT\T3importExport\Tests\Unit\Schema;

use CPSIT\ImportExportCore\Attribute\AsComponent;
use CPSIT\ImportExportCore\DependencyInjection\CoreServices;
use CPSIT\ImportExportCore\Factory\ComponentIdentifier;
use CPSIT\ImportExportCore\Schema\ComponentSchemaRegistry;
use CPSIT\ImportExportCore\Schema\JsonSchemaConfigurationValidator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The components in the YAML examples of the documentation are valid for
 * the schemas of the core and of the extension: read as PHP arrays, as by
 * the configuration loader, and validated as by the component factory with
 * validation enabled. Components named by class name are validated against
 * the schema of the identifier of the class. Entries without `config`
 * (fragments that only show how a component is referenced) and components
 * without identifier or schema are not checked.
 */
class DocumentationConfigurationTest extends TestCase
{
    private const array DOCUMENTATION = [
        __DIR__ . '/../../../Documentation',
        __DIR__ . '/../../../README.md',
    ];

    /**
     * Blocks that are incomplete on purpose, by file name and a text in the
     * block: the base file of the example for merged files, whose `file` is
     * set by the next file
     */
    private const array INCOMPLETE_BLOCKS = [
        'YAML_CONFIGURATION.md' => 'label: "Base Import Task"',
    ];

    #[Test]
    public function componentsInTheDocumentationAreValid(): void
    {
        $registry = new ComponentSchemaRegistry();
        $registry->addDirectory(ComponentSchemaTest::SCHEMA_DIRECTORY);
        $validator = new JsonSchemaConfigurationValidator($registry);
        $identifiers = self::identifiersByClass();

        $checked = [];
        $rejected = [];
        foreach (self::componentEntries() as $location => $entry) {
            $name = $entry['component'] ?? $entry['class'];
            $identifier = ComponentIdentifier::isValid($name) ? $name : $identifiers[ltrim($name, '\\')] ?? null;
            if ($identifier === null || !$validator->hasSchema($identifier)) {
                continue;
            }
            $configuration = $entry['config'] ?? [];
            self::assertIsArray($configuration, $location);
            $checked[$identifier] = true;
            foreach ($validator->validate($identifier, $configuration) as $violation) {
                $rejected[] = sprintf('%s (%s): %s: %s', $location, $identifier, $violation->describePath(), $violation->message);
            }
        }

        self::assertSame([], $rejected);
        // examples of most components of the extension are checked
        $ofExtension = array_intersect_key($checked, ComponentSchemaTest::components());
        self::assertGreaterThanOrEqual(15, count($ofExtension), implode(', ', array_keys($ofExtension)));
    }

    /**
     * @return array<string, string> identifiers by class, of the core and the extension
     */
    private static function identifiersByClass(): array
    {
        $identifiers = array_flip(ComponentSchemaTest::components());
        foreach (CoreServices::COMPONENTS as $className) {
            foreach ((new \ReflectionClass($className))->getAttributes(AsComponent::class) as $attribute) {
                $identifiers[$className] ??= $attribute->newInstance()->identifier;
            }
        }

        return $identifiers;
    }

    /**
     * Component entries with `config` in the YAML code blocks
     *
     * @return iterable<string, array<string, mixed>>
     */
    private static function componentEntries(): iterable
    {
        foreach (self::markdownFiles() as $file) {
            preg_match_all('/^```yaml\n(.*?)^```/ms', (string)file_get_contents($file), $matches);
            foreach ($matches[1] as $index => $block) {
                $marker = self::INCOMPLETE_BLOCKS[basename($file)] ?? null;
                if ($marker !== null && str_contains($block, $marker)) {
                    continue;
                }
                try {
                    $yaml = Yaml::parse($block);
                } catch (ParseException) {
                    continue;
                }
                foreach (self::entries($yaml) as $number => $entry) {
                    yield basename(dirname($file)) . '/' . basename($file) . ' block ' . ($index + 1) . ' entry ' . ($number + 1) => $entry;
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function markdownFiles(): array
    {
        $files = [];
        foreach (self::DOCUMENTATION as $path) {
            if (is_file($path)) {
                $files[] = $path;
                continue;
            }
            $directory = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($directory as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'md') {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * Maps with a string in `class` or `component` and with `config`, at
     * any level
     *
     * @return list<array<string, mixed>>
     */
    private static function entries(mixed $data): array
    {
        if (!is_array($data)) {
            return [];
        }
        $entries = [];
        $name = $data['component'] ?? $data['class'] ?? null;
        if (is_string($name) && array_key_exists('config', $data)) {
            /** @var array<string, mixed> $data */
            $entries[] = $data;
        }
        foreach ($data as $key => $value) {
            if ($key !== 'config') {
                array_push($entries, ...self::entries($value));
            }
        }

        return $entries;
    }
}
