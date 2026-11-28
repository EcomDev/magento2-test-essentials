<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Database;

use Magento\Framework\DB\LoggerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class QueryLoggerTest extends TestCase
{
    #[Test]
    public function capturesOnlySqlQueries()
    {
        $logger = QueryLogger::new();

        $logger->logStats(LoggerInterface::TYPE_CONNECT, '');
        $logger->logStats(LoggerInterface::TYPE_TRANSACTION, 'BEGIN');
        $logger->logStats(LoggerInterface::TYPE_QUERY, 'SELECT * FROM store');
        $logger->logStats(LoggerInterface::TYPE_QUERY, 'ALTER TABLE store ADD COLUMN test INT');

        $this->assertSame(
            [
                'SELECT * FROM store',
                'ALTER TABLE store ADD COLUMN test INT',
            ],
            $logger->queries()
        );
    }

    #[Test]
    public function filtersDdlAndMatchingQueries()
    {
        $logger = QueryLogger::new();

        $logger->logStats(LoggerInterface::TYPE_QUERY, 'SELECT * FROM store');
        $logger->logStats(LoggerInterface::TYPE_QUERY, 'CREATE TABLE foo (id INT)');
        $logger->logStats(LoggerInterface::TYPE_QUERY, 'ALTER TABLE foo ADD COLUMN bar INT');
        $logger->logStats(LoggerInterface::TYPE_QUERY, 'INSERT INTO foo VALUES (1)');

        $this->assertSame(
            [
                'CREATE TABLE foo (id INT)',
                'ALTER TABLE foo ADD COLUMN bar INT',
            ],
            $logger->ddlQueries()
        );

        $this->assertSame(
            [
                'CREATE TABLE foo (id INT)',
                'ALTER TABLE foo ADD COLUMN bar INT',
                'INSERT INTO foo VALUES (1)',
            ],
            $logger->matching('/\bfoo\b/')
        );
    }

    #[Test]
    public function resetsCapturedQueries()
    {
        $logger = QueryLogger::new();
        $logger->logStats(LoggerInterface::TYPE_QUERY, 'SELECT 1');

        $logger->reset();

        $this->assertSame([], $logger->queries());
    }
}
