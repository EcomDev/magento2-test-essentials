<?php

declare(strict_types=1);

namespace EcomDev\Magento2TestEssentials;

use InvalidArgumentException;
use Magento\Framework\Component\ComponentRegistrar;

final class ModuleUtility
{
    public static function etcFile(string $moduleName, string $file): string
    {
        $registrar = new ComponentRegistrar();

        $modulePath = $registrar->getPath(
            ComponentRegistrar::MODULE,
            $moduleName
        );

        if ($modulePath === null) {
            throw new InvalidArgumentException(sprintf('Module %s is not registered', $moduleName));
        }

        $etcPath = realpath(sprintf('%s/etc', $modulePath));
        $filePath = $etcPath !== false ? realpath(sprintf('%s/%s', $etcPath, $file)) : false;

        if ($etcPath === false || $filePath === false) {
            throw new InvalidArgumentException(sprintf('File %s does not exist in module %s', $file, $moduleName));
        }

        if (!str_starts_with($filePath, $etcPath . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
            throw new InvalidArgumentException(sprintf('File %s does not exist in module %s', $file, $moduleName));
        }

        return $filePath;
    }
}
