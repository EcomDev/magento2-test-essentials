<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\Schema;

use Magento\Framework\Config\FileResolverInterface;

/**
 * Resolves in-memory XML schema file contents for Magento config readers
 *
 * @internal
 */
final readonly class FileContentResolver implements FileResolverInterface
{
    /**
     * Initializes resolver with XML file contents
     *
     * @param string[] $contents
     */
    public function __construct(private array $contents)
    {
    }

    /**
     * Returns configured XML contents for all scopes
     *
     * @return string[]
     */
    public function get($filename, $scope)
    {
        return $this->contents;
    }
}
