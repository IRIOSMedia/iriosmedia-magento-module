<?php
declare(strict_types=1);

namespace Irios\Media\Controller;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;

/**
 * /irios-sw.js, at the root of the store (or of its store view URL): the IRIOS Media push service worker. A service
 * worker only receives the notifications of the paths under its own URL, so it cannot be a static file under
 * /static/. Forwarded to irios/push/serviceWorker.
 */
class Router implements RouterInterface
{
    public const PATH = 'irios-sw.js';

    public function __construct(private readonly ActionFactory $actions)
    {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        if (trim((string) $request->getPathInfo(), '/') !== self::PATH || $request->getModuleName() === 'irios') {
            return null;
        }
        $request->setModuleName('irios')->setControllerName('push')->setActionName('serviceWorker');
        return $this->actions->create(Forward::class);
    }
}
