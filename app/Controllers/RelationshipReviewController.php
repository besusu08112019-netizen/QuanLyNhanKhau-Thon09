<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Database;
use App\Models\Citizen;
use RuntimeException;

final class RelationshipReviewController extends BaseController
{
    private Citizen $citizens;

    public function __construct($request)
    {
        parent::__construct($request);
        $this->citizens = new Citizen();
    }

    public function index(): void
    {
        $this->requirePermission('citizen', 'read');
        $this->ok($this->citizens->relationshipReview($this->query()));
    }

    public function update(string $id): void
    {
        $this->save($id, false);
    }

    public function correctInvalid(string $id): void
    {
        $this->save($id, true);
    }

    private function save(string $id, bool $reviewInvalid): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $citizenId = (int) $id;
        $input = $this->input('relationship');
        $relationship = is_string($input) ? trim($input) : '';
        if ($relationship === '') $this->fail('Vui lòng chọn quan hệ cần xác nhận', 422);

        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $before = $this->citizens->findForUpdate($citizenId);
            if (!$before) {
                $db->rollBack();
                $this->fail('Không tìm thấy nhân khẩu', 404);
            }
            $after = $this->citizens->confirmRelationship($citizenId, $relationship, (int) $user['id'], $reviewInvalid);
            $this->audit($user, 'citizen', 'relationship_review', 'Xác nhận quan hệ trong hộ', $citizenId, [
                'citizen_id' => $citizenId,
                'household_id' => $after['household_id'] ?? $before['household_id'] ?? null,
                'old_relationship' => $before['relationship'] ?? null,
                'new_relationship' => $after['relationship'] ?? null,
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (!$e instanceof RuntimeException) throw $e;
            $code = $e->getMessage();
            if ($code === 'HEAD_CHANGE_REQUIRES_SEPARATE_WORKFLOW') {
                $this->fail('Hãy dùng chức năng đổi chủ hộ để thay đổi chủ hộ hiện tại.', 409);
            }
            if ($code === 'INVALID_RELATIONSHIP_OPTION') {
                $this->fail('Quan hệ không nằm trong danh mục chuẩn', 422);
            }
            if ($code === 'RELATIONSHIP_ALREADY_RESOLVED') {
                $this->fail('Quan hệ đã được cập nhật. Hãy tải lại danh sách để kiểm tra.', 409);
            }
            if ($code === 'CITIZEN_NOT_CURRENT') {
                $this->fail('Nhân khẩu không còn hiện hành', 409);
            }
            throw $e;
        }

        $this->ok($after);
    }
}
