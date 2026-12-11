<?php

namespace ExpressionEngine\Tests\Service\Database;

use ExpressionEngine\Service\Database\Connection;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

class ConnectionIndexesTest extends TestCase
{
    /**
     * Read indexes through the receiving connection using its configured prefix.
     *
     * @return void
     */
    public function testGetIndexesUsesThisConnectionsCatalog()
    {
        $connection = $this->getMockBuilder(Connection::class)
            ->setConstructorArgs([['dbprefix' => 'editor_']])
            ->onlyMethods(['isOpen', 'open', 'query'])
            ->getMock();
        $connection->method('isOpen')->willReturn(false);
        $connection->expects($this->once())->method('open');

        $tables = $this->createMock(PDOStatement::class);
        $tables->expects($this->once())->method('fetchAll')->with(PDO::FETCH_COLUMN)->willReturn(['editor_entries']);
        $indexes = $this->createMock(PDOStatement::class);
        $indexes->expects($this->once())->method('fetchAll')->with(PDO::FETCH_ASSOC)
            ->willReturn([['Column_name' => 'title', 'Key_name' => 'by_title']]);
        $connection->expects($this->exactly(2))->method('query')->willReturnMap([
            ['SHOW TABLES', $tables],
            ['SHOW INDEX FROM `editor_entries`', $indexes],
        ]);

        $this->assertSame([['column_name' => 'title', 'key_name' => 'by_title']], $connection->get_indexes('entries'));
    }
}
