<?php

namespace App\Controllers;

use App\Core\Authorization\ControlCenterAuthorizationException;
use App\Core\Authorization\ControlCenterAuthorizationFactory;
use App\Core\BaseController;
use App\Core\PortalContext;
use App\Core\Response;
use App\Services\ControlCenterService;

final class ControlCenterController extends BaseController
{
    private ControlCenterService $service;

    public function __construct(\App\Core\Request $request)
    {
        parent::__construct($request);
        $this->service = new ControlCenterService();
    }

    public function status(): void
    {
        $this->send($this->service->status());
    }

    public function dashboard(): void
    {
        $this->respond('control_center.dashboard.read', fn() => $this->service->dashboard());
    }

    public function units(): void
    {
        $this->respond('control_center.units.read', fn() => ['items' => $this->service->units()]);
    }

    public function accounts(): void
    {
        $this->respond('control_center.users.read', fn() => $this->service->accounts());
    }

    public function monitoring(): void
    {
        $this->respond('control_center.monitoring.read', fn() => $this->service->monitoring());
    }

    public function auditLogs(): void
    {
        $this->respond('control_center.audit.read', fn() => $this->service->audit($this->query()));
    }

    private function respond(string $permission, callable $load): void
    {
        try {
            ControlCenterAuthorizationFactory::make($this->request)->authorize($permission);
        } catch (ControlCenterAuthorizationException $e) {
            Response::error($e->getMessage(), $e->status());
            return;
        }
        $this->send($load());
    }

    private function send(array $data): void
    {
        Response::ok([
            'portal' => PortalContext::type(),
            'host' => PortalContext::host(),
        ] + $data);
    }
}
