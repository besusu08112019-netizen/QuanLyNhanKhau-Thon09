<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Services\DataQualityService;

final class DataQualityController extends BaseController
{
    private DataQualityService $service;

    public function __construct($request)
    {
        parent::__construct($request);
        $this->service = new DataQualityService();
    }

    public function summary(): void
    {
        $this->requirePermission('report', 'read');
        $this->ok($this->service->summary($this->query()));
    }

    public function issues(): void
    {
        $this->requirePermission('report', 'read');
        $this->ok($this->service->issueList($this->query()));
    }

    public function issueDetail(): void
    {
        $this->requirePermission('report', 'read');
        $code = trim((string) $this->query('code', ''));
        if ($code === '') {
            $this->fail('Thieu ma loi du lieu', 422);
        }
        $this->requirePermission('household', 'read');
        $householdOnly = ['household.missing_code', 'household.missing_address', 'identity.duplicate_household_code'];
        if (!in_array($code, $householdOnly, true)) {
            $this->requirePermission('citizen', 'read');
        }
        if ($code === 'policy.eligible_health_insurance_missing') {
            $this->requirePermission('policy_subjects', 'read');
        }
        $this->ok($this->service->issueDetail($code, $this->query()));
    }
}
