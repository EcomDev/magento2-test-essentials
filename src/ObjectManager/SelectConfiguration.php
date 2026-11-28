<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials\ObjectManager;

use EcomDev\Magento2TestEssentials\ObjectManager;
use Magento\Framework\DB\Select\ColumnsRenderer;
use Magento\Framework\DB\Select\DistinctRenderer;
use Magento\Framework\DB\Select\ForUpdateRenderer;
use Magento\Framework\DB\Select\FromRenderer;
use Magento\Framework\DB\Select\GroupRenderer;
use Magento\Framework\DB\Select\HavingRenderer;
use Magento\Framework\DB\Select\LimitRenderer;
use Magento\Framework\DB\Select\OrderRenderer;
use Magento\Framework\DB\Select\SelectRenderer;
use Magento\Framework\DB\Select\UnionRenderer;
use Magento\Framework\DB\Select\WhereRenderer;
use Magento\Framework\DB\SelectFactory;

/**
 * Configures Magento DB SelectRenderer and SelectFactory
 */
final readonly class SelectConfiguration implements Configuration
{
    private const RENDERERS = [
        'distinct' => ['class' => DistinctRenderer::class, 'sort' => 100, 'part' => 'distinct'],
        'columns' => ['class' => ColumnsRenderer::class, 'sort' => 200, 'part' => 'columns'],
        'union' => ['class' => UnionRenderer::class, 'sort' => 300, 'part' => 'union'],
        'from' => ['class' => FromRenderer::class, 'sort' => 400, 'part' => 'from'],
        'where' => ['class' => WhereRenderer::class, 'sort' => 500, 'part' => 'where'],
        'group' => ['class' => GroupRenderer::class, 'sort' => 600, 'part' => 'group'],
        'having' => ['class' => HavingRenderer::class, 'sort' => 700, 'part' => 'having'],
        'order' => ['class' => OrderRenderer::class, 'sort' => 800, 'part' => 'order'],
        'limit' => ['class' => LimitRenderer::class, 'sort' => 900, 'part' => 'limitcount'],
        'for_update' => ['class' => ForUpdateRenderer::class, 'sort' => 1000, 'part' => 'forupdate'],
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
        return $objectManager
            ->withFactory(SelectRenderer::class, static function (ObjectManager $objectManager): SelectRenderer {
                $parts = [];
                foreach (self::RENDERERS as $key => $config) {
                    $parts[$key] = [
                        'renderer' => $objectManager->create($config['class']),
                        'sort' => $config['sort'],
                        'part' => $config['part'],
                    ];
                }

                // @phpstan-ignore argument.type
                return new SelectRenderer($parts);
            })
            ->withAutowire(SelectFactory::class);
    }
}
