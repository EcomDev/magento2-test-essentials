<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\ObjectManager;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Config\Dom;
use Magento\Framework\Config\Dom\UrnResolver;
use Magento\Framework\Config\FileResolverByModule;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Config\Reader\Filesystem as XmlReader;
use Magento\Framework\Config\SchemaLocator;
use Magento\Framework\Config\ValidationState\Configurable as ConfigurableValidationState;
use Magento\Framework\DB\Adapter\SqlVersionProvider;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Setup\Declaration\Schema\Comparator;
use Magento\Framework\Setup\Declaration\Schema\Config\Converter;
use Magento\Framework\Setup\Declaration\Schema\DataSavior\ColumnSavior;
use Magento\Framework\Setup\Declaration\Schema\DataSavior\DumpAccessorInterface;
use Magento\Framework\Setup\Declaration\Schema\DataSavior\SelectGenerator;
use Magento\Framework\Setup\Declaration\Schema\DataSavior\SelectGeneratorFactory;
use Magento\Framework\Setup\Declaration\Schema\DataSavior\TableSavior;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaReaderInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\DbSchemaWriterInterface;
use Magento\Framework\Setup\Declaration\Schema\Db\DefinitionAggregator;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DbSchemaReader;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DbSchemaWriter;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DDL\Triggers\MigrateDataFrom;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\DDL\Triggers\MigrateDataFromAnotherTable;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Blob as DbBlob;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Boolean as DbBoolean;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Comment as DbComment;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Date as DbDate;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Identity as DbIdentity;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Integer as DbInteger;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Json as DbJson;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Nullable as DbNullable;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\OnUpdate as DbOnUpdate;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Real as DbReal;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\StringBinary as DbStringBinary;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Timestamp as DbTimestamp;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Columns\Unsigned as DbUnsigned;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Constraints\ForeignKey as DbForeignKey;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Constraints\Internal as DbInternal;
use Magento\Framework\Setup\Declaration\Schema\Db\MySQL\Definition\Index as DbIndex;
use Magento\Framework\Setup\Declaration\Schema\Db\SchemaBuilder as DbSchemaBuilder;
use Magento\Framework\Setup\Declaration\Schema\Db\Statement;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementAggregator;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementAggregatorFactory;
use Magento\Framework\Setup\Declaration\Schema\Db\StatementFactory;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ReaderComposite;
use Magento\Framework\Setup\Declaration\Schema\Declaration\SchemaBuilder as DeclarativeSchemaBuilder;
use Magento\Framework\Setup\Declaration\Schema\Declaration\TableElement\ElementNameResolver;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ValidationComposite;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ValidationRules\AutoIncrementColumnValidation;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ValidationRules\CheckReferenceColumnHasIndex;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ValidationRules\IncosistentReferenceDefinition;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ValidationRules\PrimaryKeyCanBeCreated;
use Magento\Framework\Setup\Declaration\Schema\Declaration\ValidationRules\RealTypes;
use Magento\Framework\Setup\Declaration\Schema\Diff\Diff;
use Magento\Framework\Setup\Declaration\Schema\Diff\DiffFactory;
use Magento\Framework\Setup\Declaration\Schema\Diff\DiffManager;
use Magento\Framework\Setup\Declaration\Schema\Diff\SchemaDiff;
use Magento\Framework\Setup\Declaration\Schema\Diff\TableDiff;
use Magento\Framework\Setup\Declaration\Schema\DryRunLogger;
use Magento\Framework\Setup\Declaration\Schema\Dto\ElementFactory;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Blob;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Boolean;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Date;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Foreign;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Index;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Integer;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Json;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\LongBlob;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\LongText;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\MediumBlob;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\MediumText;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Primary;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Real;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\StringBinary;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Table;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Text;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Timestamp;
use Magento\Framework\Setup\Declaration\Schema\Dto\Factories\Unique;
use Magento\Framework\Setup\Declaration\Schema\Dto\SchemaFactory;
use Magento\Framework\Setup\Declaration\Schema\ElementHistory;
use Magento\Framework\Setup\Declaration\Schema\ElementHistoryFactory;
use Magento\Framework\Setup\Declaration\Schema\FileSystem\Csv;
use Magento\Framework\Setup\Declaration\Schema\Operations\AddColumn;
use Magento\Framework\Setup\Declaration\Schema\Operations\AddComplexElement;
use Magento\Framework\Setup\Declaration\Schema\Operations\CreateTable;
use Magento\Framework\Setup\Declaration\Schema\Operations\DropElement;
use Magento\Framework\Setup\Declaration\Schema\Operations\DropReference;
use Magento\Framework\Setup\Declaration\Schema\Operations\DropTable;
use Magento\Framework\Setup\Declaration\Schema\Operations\ModifyColumn;
use Magento\Framework\Setup\Declaration\Schema\Operations\ModifyTable;
use Magento\Framework\Setup\Declaration\Schema\Operations\ReCreateTable;
use Magento\Framework\Setup\Declaration\Schema\OperationsExecutor;
use Magento\Framework\Setup\Declaration\Schema\SchemaConfig;
use Magento\Framework\Setup\Declaration\Schema\SchemaConfigInterface;
use Magento\Framework\Setup\Declaration\Schema\Sharding;
use Magento\Framework\Stdlib\BooleanUtils;
use Psr\Log\LoggerInterface as PsrLoggerInterface;

/**
 * Configures Magento declarative schema (db_schema.xml) reader, diff, and executor stack
 */
final readonly class SchemaConfiguration implements Configuration
{
    private const SCHEMA_XSD_URN = 'urn:magento:framework:Setup/Declaration/Schema/etc/schema.xsd';

    private const DTO_TYPE_FACTORIES = [
        'table' => Table::class,
        'decimal' => Real::class,
        'float' => Real::class,
        'double' => Real::class,
        'smallint' => Integer::class,
        'tinyint' => Integer::class,
        'bigint' => Integer::class,
        'int' => Integer::class,
        'date' => Date::class,
        'timestamp' => Timestamp::class,
        'datetime' => Timestamp::class,
        'longtext' => LongText::class,
        'mediumtext' => MediumText::class,
        'text' => Text::class,
        'varchar' => StringBinary::class,
        'char' => StringBinary::class,
        'varbinary' => StringBinary::class,
        'blob' => Blob::class,
        'mediumblob' => MediumBlob::class,
        'longblob' => LongBlob::class,
        'boolean' => Boolean::class,
        'unique' => Unique::class,
        'primary' => Primary::class,
        'foreign' => Foreign::class,
        'index' => Index::class,
        'json' => Json::class,
    ];

    private const DB_DEFINITION_PROCESSORS = [
        'boolean' => DbBoolean::class,
        'int' => DbInteger::class,
        'smallint' => DbInteger::class,
        'tinyint' => DbInteger::class,
        'bigint' => DbInteger::class,
        'decimal' => DbReal::class,
        'float' => DbReal::class,
        'double' => DbReal::class,
        'text' => DbBlob::class,
        'blob' => DbBlob::class,
        'mediumblob' => DbBlob::class,
        'longblob' => DbBlob::class,
        'mediumtext' => DbBlob::class,
        'longtext' => DbBlob::class,
        'datetime' => DbTimestamp::class,
        'date' => DbDate::class,
        'timestamp' => DbTimestamp::class,
        'char' => DbStringBinary::class,
        'varchar' => DbStringBinary::class,
        'binary' => DbStringBinary::class,
        'varbinary' => DbStringBinary::class,
        'json' => DbJson::class,
        'index' => DbIndex::class,
        'unique' => DbInternal::class,
        'primary' => DbInternal::class,
        'constraint' => DbInternal::class,
        'reference' => DbForeignKey::class,
    ];

    private const OPERATIONS = [
        'recreate_table' => ReCreateTable::class,
        'create_table' => CreateTable::class,
        'drop_table' => DropTable::class,
        'drop_reference' => DropReference::class,
        'modify_column' => ModifyColumn::class,
        'add_column' => AddColumn::class,
        'drop_element' => DropElement::class,
        'add_complex_element' => AddComplexElement::class,
        'modify_table' => ModifyTable::class,
    ];

    private const VALIDATION_RULES = [
        'check_references' => CheckReferenceColumnHasIndex::class,
        'real_types' => RealTypes::class,
        'check_primary_key' => PrimaryKeyCanBeCreated::class,
        'inconsistence_references' => IncosistentReferenceDefinition::class,
        'auto_increment_validation' => AutoIncrementColumnValidation::class,
    ];

    private const AUTOWIRED_CLASSES = [
        DirectoryList::class,
        FileDriver::class,
        UrnResolver::class,
        BooleanUtils::class,
        Converter::class,
        Comparator::class,
        SchemaFactory::class,
        ElementHistoryFactory::class,
        ElementHistory::class,
        StatementFactory::class,
        Statement::class,
        StatementAggregatorFactory::class,
        StatementAggregator::class,
        DiffFactory::class,
        Diff::class,
        DiffManager::class,
        TableDiff::class,
        SchemaDiff::class,
        DryRunLogger::class,
        SelectGeneratorFactory::class,
        SelectGenerator::class,
        TableSavior::class,
        ColumnSavior::class,
        Csv::class,
        ElementNameResolver::class,
        DbSchemaReader::class,
        DbSchemaWriter::class,
        DbSchemaBuilder::class,
        DeclarativeSchemaBuilder::class,
        SchemaConfig::class,
        MigrateDataFrom::class,
        MigrateDataFromAnotherTable::class,
        DbBlob::class,
        DbBoolean::class,
        DbComment::class,
        DbDate::class,
        DbIdentity::class,
        DbInteger::class,
        DbJson::class,
        DbNullable::class,
        DbOnUpdate::class,
        DbReal::class,
        DbStringBinary::class,
        DbTimestamp::class,
        DbUnsigned::class,
        DbForeignKey::class,
        DbInternal::class,
        DbIndex::class,
        Blob::class,
        Boolean::class,
        Date::class,
        Foreign::class,
        Index::class,
        Integer::class,
        Json::class,
        LongBlob::class,
        LongText::class,
        MediumBlob::class,
        MediumText::class,
        Primary::class,
        Real::class,
        StringBinary::class,
        Text::class,
        Timestamp::class,
        Unique::class,
        AddComplexElement::class,
        DropElement::class,
        DropReference::class,
        DropTable::class,
        ModifyColumn::class,
        ModifyTable::class,
        ReCreateTable::class,
        CheckReferenceColumnHasIndex::class,
        RealTypes::class,
        PrimaryKeyCanBeCreated::class,
        IncosistentReferenceDefinition::class,
        AutoIncrementColumnValidation::class,
        FileResolverByModule::class,
    ];

    private function __construct()
    {
    }

    public static function new(): self
    {
        return new self();
    }

    public function configure(ObjectManager $objectManager): ObjectManager
    {
        foreach (self::AUTOWIRED_CLASSES as $class) {
            $objectManager = $objectManager->withAutowire($class);
        }

        return $objectManager
            ->withDefaultArguments(DirectoryList::class, ['root' => sys_get_temp_dir()])
            ->withAutoResolvedArgument(DbSchemaBuilder::class, 'logger', PsrLoggerInterface::class)
            ->withAutoResolvedArgument(DbSchemaWriter::class, 'dtoFactoriesTable', Table::class)
            ->withDefaultObject(FileResolverInterface::class, $objectManager->get(FileResolverByModule::class))
            ->withFactory(
                DbSchemaReaderInterface::class,
                static fn (ObjectManager $objectManager, array $args) => $objectManager
                    ->create(DbSchemaReader::class, $args)
            )
            ->withFactory(
                DbSchemaWriterInterface::class,
                static fn (ObjectManager $objectManager, array $args) => $objectManager
                    ->create(DbSchemaWriter::class, $args)
            )
            ->withFactory(
                SchemaConfigInterface::class,
                static fn (ObjectManager $objectManager, array $args) => $objectManager
                    ->create(SchemaConfig::class, $args)
            )
            ->withFactory(
                DumpAccessorInterface::class,
                static fn (ObjectManager $objectManager, array $args) => $objectManager->create(Csv::class, $args)
            )
            ->withFactory(
                ElementFactory::class,
                static fn (ObjectManager $objectManager): ElementFactory => new ElementFactory(
                    self::resolveMap($objectManager, self::DTO_TYPE_FACTORIES),
                    $objectManager->get(BooleanUtils::class)
                )
            )
            ->withFactory(
                DefinitionAggregator::class,
                static fn (ObjectManager $objectManager): DefinitionAggregator => new DefinitionAggregator(
                    $objectManager->get(SqlVersionProvider::class),
                    self::resolveMap($objectManager, self::DB_DEFINITION_PROCESSORS)
                )
            )
            ->withFactory(
                AddColumn::class,
                static fn (ObjectManager $objectManager): AddColumn => new AddColumn(
                    $objectManager->get(DefinitionAggregator::class),
                    $objectManager->get(DbSchemaWriterInterface::class),
                    $objectManager->get(ElementFactory::class),
                    $objectManager->get(ElementHistoryFactory::class),
                    $objectManager->get(AddComplexElement::class),
                    $objectManager->get(DropElement::class),
                    ['migrateDataFromSameTable' => $objectManager->get(MigrateDataFrom::class)]
                )
            )
            ->withFactory(
                CreateTable::class,
                static fn (ObjectManager $objectManager): CreateTable => new CreateTable(
                    $objectManager->get(DbSchemaWriterInterface::class),
                    $objectManager->get(DefinitionAggregator::class),
                    $objectManager->get(ElementHistoryFactory::class),
                    [],
                    ['migrateDataFromAnotherTable' => $objectManager->get(MigrateDataFromAnotherTable::class)]
                )
            )
            ->withFactory(
                ValidationComposite::class,
                static fn (ObjectManager $objectManager): ValidationComposite => new ValidationComposite(
                    self::resolveMap($objectManager, self::VALIDATION_RULES)
                )
            )
            ->withFactory(
                OperationsExecutor::class,
                static fn (ObjectManager $objectManager): OperationsExecutor => new OperationsExecutor(
                    self::resolveMap($objectManager, self::OPERATIONS),
                    [
                        'table_savior' => $objectManager->get(TableSavior::class),
                        'column_savior' => $objectManager->get(ColumnSavior::class),
                    ],
                    $objectManager->get(Sharding::class),
                    $objectManager->get(ResourceConnection::class),
                    $objectManager->get(StatementFactory::class),
                    $objectManager->get(DbSchemaWriterInterface::class),
                    $objectManager->get(StatementAggregatorFactory::class),
                    $objectManager->get(DryRunLogger::class)
                )
            )
            ->withFactory(
                XmlReader::class,
                static fn (ObjectManager $objectManager): XmlReader => new XmlReader(
                    $objectManager->get(FileResolverInterface::class),
                    $objectManager->get(Converter::class),
                    new SchemaLocator($objectManager->get(UrnResolver::class), self::SCHEMA_XSD_URN),
                    new ConfigurableValidationState(true),
                    'db_schema.xml',
                    [
                        '/schema/table' => 'name',
                        '/schema/table/column' => 'name',
                        '/schema/table/constraint' => 'referenceId',
                        '/schema/table/index' => 'referenceId',
                        '/schema/table/index/column' => 'name',
                        '/schema/table/constraint/column' => 'name',
                    ],
                    Dom::class,
                    'global',
                    'xsi:type'
                )
            )
            ->withFactory(
                ReaderComposite::class,
                static fn (ObjectManager $objectManager): ReaderComposite => new ReaderComposite(
                    $objectManager->get(DeploymentConfig::class),
                    ['xml' => $objectManager->get(XmlReader::class)]
                )
            );
    }

    /**
     * Resolves a class-map into instantiated objects from ObjectManager
     *
     * @param array<string, class-string<T>> $classMap
     *
     * @return   array<string, T>
     * @template T of object
     */
    private static function resolveMap(ObjectManager $objectManager, array $classMap): array
    {
        $resolved = [];
        foreach ($classMap as $key => $class) {
            $resolved[$key] = $objectManager->get($class);
        }

        return $resolved;
    }
}
