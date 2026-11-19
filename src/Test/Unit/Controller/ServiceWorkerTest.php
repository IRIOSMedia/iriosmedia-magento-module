<?php
declare(strict_types=1);

namespace Irios\Media\Test\Unit\Controller;

use Irios\Media\Controller\Push\ServiceWorker;
use Irios\Media\Controller\Router;
use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;

class ServiceWorkerTest extends TestCase
{
    public function testScopeIsThePathOfTheStoreViewUrl(): void
    {
        $this->assertSame('/', ServiceWorker::scope('https://shop.example/'));
        $this->assertSame('/', ServiceWorker::scope('https://shop.example'));
        $this->assertSame('/es/', ServiceWorker::scope('https://shop.example/es/'));
    }

    public function testTheRouterServesOnlyTheServiceWorkerPath(): void
    {
        $forward = $this->createMock(Forward::class);
        $actions = $this->createMock(ActionFactory::class);
        $actions->method('create')->willReturn($forward);
        $router = new Router($actions);

        $request = $this->getMockBuilder(Http::class)->disableOriginalConstructor()
            ->onlyMethods(['getPathInfo', 'getModuleName', 'setModuleName', 'setControllerName', 'setActionName'])->getMock();
        $request->method('getPathInfo')->willReturn('/irios-sw.js');
        $request->method('getModuleName')->willReturn(null);
        $request->expects($this->once())->method('setModuleName')->with('irios')->willReturnSelf();
        $request->expects($this->once())->method('setControllerName')->with('push')->willReturnSelf();
        $request->expects($this->once())->method('setActionName')->with('serviceWorker')->willReturnSelf();
        $this->assertSame($forward, $router->match($request));

        $other = $this->getMockBuilder(Http::class)->disableOriginalConstructor()
            ->onlyMethods(['getPathInfo'])->getMock();
        $other->method('getPathInfo')->willReturn('/irios-sw.js.map');
        $this->assertNull($router->match($other));
    }
}
