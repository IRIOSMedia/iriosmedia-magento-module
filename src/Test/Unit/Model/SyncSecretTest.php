<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Model;

use Irios\Media\Model\SyncSecret;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;

/** The secret of the stock notices is generated once, kept encrypted, and the first one written wins. */
class SyncSecretTest extends TestCase
{
    /** @var array<string, string> core_config_data rows by path (the value as stored, encrypted) */
    private array $rows = [];
    /** @var string|null A secret another request writes between the read and the insert */
    private ?string $racedBy = null;

    private function secret(): SyncSecret
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturnCallback(fn () => $this->rows[SyncSecret::PATH] ?? false);
        $connection->method('insertArray')->willReturnCallback(function ($table, $columns, $data, $mode) {
            $this->assertSame(AdapterInterface::INSERT_IGNORE, $mode);
            if ($this->racedBy !== null) {
                $this->rows[SyncSecret::PATH] = 'enc:' . $this->racedBy;
                return 0;
            }
            $this->rows[SyncSecret::PATH] = $this->rows[SyncSecret::PATH] ?? $data[0][3];
            return 1;
        });
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('encrypt')->willReturnCallback(fn ($value) => 'enc:' . $value);
        $encryptor->method('decrypt')->willReturnCallback(fn ($value) => substr((string) $value, 4));
        return new SyncSecret($resource, $encryptor);
    }

    public function testGeneratesTheSecretOnceAndKeepsItEncrypted(): void
    {
        $first = $this->secret()->get();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $first);
        $this->assertSame('enc:' . $first, $this->rows[SyncSecret::PATH]);
        $this->assertSame($first, $this->secret()->get());
    }

    public function testKeepsTheSecretAnotherRequestWroteAtTheSameMoment(): void
    {
        $this->racedBy = str_repeat('c', 48);
        $this->assertSame(str_repeat('c', 48), $this->secret()->get());
    }
}
