<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use EcomDev\Magento2TestEssentials\ObjectManager\SchemaConfiguration;
use EcomDev\Magento2TestEssentials\Schema\FileContentResolver;
use EcomDev\Magento2TestEssentials\Schema\FilteredDbSchemaReader;
use InvalidArgumentException;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Config\FileResolverByModule;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaReaderInterface;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ReaderComposite;
use Magento\Framework\Setup\Declaration\Schema\Declaration\SchemaBuilder as DeclarativeSchemaBuilder;
use Magento\Framework\Setup\Declaration\Schema\Diff\SchemaDiff;
use Magento\Framework\Setup\Declaration\Schema\Dto\Schema;
use Magento\Framework\Setup\Declaration\Schema\Dto\SchemaFactory;
use Magento\Framework\Setup\Declaration\Schema\OperationsExecutor;
use Magento\Framework\Setup\Declaration\Schema\SchemaConfigInterface;
use Magento\Framework\Setup\Declaration\Schema\Sharding;

/**
 * Applies db_schema.xml declarations and inspects live database schema in tests
 */
final readonly class SchemaUtility
{
    private function __construct(private ObjectManager $objectManager)
    {
    }

    public static function create(ObjectManager $objectManager): self
    {
        return new self(
            $objectManager->withConfiguration(SchemaConfiguration::new())
        );
    }

    /**
     * Applies one or more db_schema.xml files without dropping unrelated tables
     */
    public function applySchemaFile(string ...$schemaFiles): void
    {
        if ($schemaFiles === []) {
            return;
        }

        $objectManager = $this->objectManager->withObject(
            FileResolverInterface::class,
            new FileContentResolver($this->readSchemaFiles(...$schemaFiles))
        );

        $declarationSchema = $this->buildDeclarationSchema($objectManager);
        if ($declarationSchema === null) {
            return;
        }

        $allowedTables = array_keys($declarationSchema->getTables());
        $dbSchema = $this->buildCurrentDbSchema($objectManager, $allowedTables);

        $diff = $objectManager->get(SchemaDiff::class)->diff($declarationSchema, $dbSchema);
        $objectManager->get(OperationsExecutor::class)->execute($diff, []);
    }

    /**
     * Reads XML contents from schema file paths
     *
     * @return list<string>
     */
    private function readSchemaFiles(string ...$schemaFiles): array
    {
        $contents = [];
        foreach ($schemaFiles as $schemaFile) {
            if (!is_file($schemaFile)) {
                throw new InvalidArgumentException(sprintf('Schema file "%s" does not exist', $schemaFile));
            }

            $content = file_get_contents($schemaFile);
            if ($content !== false) {
                $contents[] = $content;
            }
        }

        return $contents;
    }

    private function buildDeclarationSchema(ObjectManager $objectManager): ?Schema
    {
        $data = $objectManager->get(ReaderComposite::class)->read(FileResolverByModule::ALL_MODULES);
        $tablesData = $data['table'] ?? [];

        if ($tablesData === []) {
            return null;
        }

        $schemaFactory = $objectManager->get(SchemaFactory::class);

        return $objectManager->get(DeclarativeSchemaBuilder::class)
            ->addTablesData($tablesData)
            ->build($schemaFactory->create());
    }

    /**
     * Builds current DB schema restricted to target tables
     *
     * @param list<string> $allowedTables
     */
    private function buildCurrentDbSchema(ObjectManager $objectManager, array $allowedTables): Schema
    {
        if (!$this->hasAnyExistingTable($objectManager, $allowedTables)) {
            return $objectManager->get(SchemaFactory::class)->create();
        }

        $filteredObjectManager = $objectManager->withObject(
            DbSchemaReaderInterface::class,
            new FilteredDbSchemaReader($objectManager->get(DbSchemaReaderInterface::class), $allowedTables)
        );

        return $filteredObjectManager->get(SchemaConfigInterface::class)->getDbConfig();
    }

    /**
     * Checks whether any target table already exists across configured shards
     *
     * @param list<string> $allowedTables
     */
    private function hasAnyExistingTable(ObjectManager $objectManager, array $allowedTables): bool
    {
        $innerReader = $objectManager->get(DbSchemaReaderInterface::class);
        $sharding = $objectManager->get(Sharding::class);

        foreach ($sharding->getResources() as $resource) {
            if (array_intersect($innerReader->readTables($resource), $allowedTables) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Applies db_schema.xml from one or more registered Magento modules
     */
    public function applyModuleSchema(string ...$moduleNames): void
    {
        $this->applySchemaFile(...array_map(
            static fn (string $moduleName): string => ModuleUtility::etcFile($moduleName, 'db_schema.xml'),
            $moduleNames
        ));
    }

    /**
     * Returns column definitions for a table
     *
     * @return array<string, array<string, mixed>>
     */
    public function tableColumns(
        string $tableName,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): array {
        return $this->schemaReader()->readColumns(
            $this->tableName($tableName, $connectionName),
            $connectionName
        );
    }

    /**
     * Returns index definitions for a table
     *
     * @return array<string, array<string, mixed>>
     */
    public function tableIndexes(
        string $tableName,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): array {
        return $this->schemaReader()->readIndexes(
            $this->tableName($tableName, $connectionName),
            $connectionName
        );
    }

    /**
     * Returns foreign key definitions for a table
     *
     * @return array<string, array<string, mixed>>
     */
    public function tableForeignKeys(
        string $tableName,
        string $connectionName = ResourceConnection::DEFAULT_CONNECTION
    ): array {
        return $this->schemaReader()->readReferences(
            $this->tableName($tableName, $connectionName),
            $connectionName
        );
    }

    private function schemaReader(): DbSchemaReaderInterface
    {
        return $this->objectManager->get(DbSchemaReaderInterface::class);
    }

    private function tableName(string $tableName, string $connectionName): string
    {
        return $this->objectManager
            ->get(ResourceConnection::class)
            ->getTableName($tableName, $connectionName);
    }
}
