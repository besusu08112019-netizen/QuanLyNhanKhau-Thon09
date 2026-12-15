<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Database;
use App\Core\Response;
use App\Models\Citizen;
use App\Models\ProfileSummary;
use App\Models\TemporaryResidenceConflictException;
use App\Models\TemporaryResidenceHousehold;
use App\Services\PopulationMovementService;
use App\Services\HealthInsuranceEligibilityService;

final class PersonController extends BaseController
{
    public function confirmSchoolInsurance(): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $ids = $this->input('ids');
        $from = $this->input('start_date');
        $to = $this->input('end_date');
        if (!is_array($ids) || !$ids || count($ids) > 500
            || array_filter($ids, static fn($id) => !is_int($id) || $id < 1)) {
            $this->fail('Vui lòng chọn từ 1 đến 500 hồ sơ học sinh, sinh viên.', 422);
        }
        foreach ([$from, $to] as $date) {
            if (!is_string($date) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                $this->fail('Vui lòng nhập đủ hai ngày hợp lệ của kỳ thẻ.', 422);
            }
        }
        $year = (int) substr($from, 0, 4);
        $firstTerm = $from >= "$year-10-01" && $to === ($year + 1) . '-12-31';
        if ($from > $to || (!$firstTerm && substr($from, 0, 4) !== substr($to, 0, 4))) {
            $this->fail('Kỳ thẻ phải cùng năm hoặc từ quý IV đến 31/12 năm sau cho học sinh mới vào lớp 1.', 422);
        }
        $review = $this->input('review_invalid') === true;
        $issues = $review ? [] : null;
        $updated = (new HealthInsuranceEligibilityService())->confirmSchoolCards(array_values(array_unique($ids)), $from, $to, (int) $user['id'], $issues);
        if ($issues) {
            $this->ok(['updated'=>0, 'issues'=>$issues]);
            return;
        }
        $this->ok(['updated' => $updated]);
    }

    private Citizen $citizens;
    private ProfileSummary $summary;
    private PopulationMovementService $movementService;
    private TemporaryResidenceHousehold $temporaryHouseholds;

    private const FLAG_FILTERS = [
        'party_member' => ['partyMember'],
        'youth_union_member' => ['youthUnionMember'],
        'women_union_member' => ['womenUnionMember', 'women_member', 'womenMember'],
        'farmers_union_member' => ['farmersUnionMember', 'farmer_member', 'farmerMember', 'farmers_member'],
        'veterans_union_member' => ['veteransUnionMember', 'veteran_member', 'veteranMember'],
        'elderly_union_member' => ['elderlyUnionMember', 'elderly_member', 'elderlyMember'],
        'martyr_relative' => ['martyrRelative'],
        'wounded_soldier' => ['woundedSoldier'],
        'sick_soldier' => ['sickSoldier'],
        'chemical_warfare_victim' => ['chemicalWarfareVictim'],
        'imprisoned_resistance_activist' => ['imprisonedResistanceActivist'],
        'youth_volunteer' => ['youthVolunteer'],
        'resistance_hero' => ['resistanceHero'],
        'revolutionary_activist' => ['revolutionaryActivist'],
        'meritorious_person' => ['meritoriousPerson'],
        'disabled_person' => ['disabledPerson', 'disabled'],
        'social_assistance' => ['socialAssistance'],
        'has_health_insurance' => ['hasHealthInsurance', 'health_insurance', 'healthInsurance'],
        'employed' => ['employed'],
        'unemployed' => ['unemployed'],
        'freelance_labor' => ['freelanceLabor'],
        'out_province_labor' => ['outProvinceLabor'],
        'foreign_labor' => ['foreignLabor'],
        'not_attending_school' => ['notAttendingSchool', 'not_school', 'notSchool'],
        'pupil' => ['pupil'],
        'student' => ['student'],
        'retired' => ['retired'],
    ];

    public function __construct($request)
    {
        parent::__construct($request);
        $this->citizens = new Citizen();
        $this->summary = new ProfileSummary();
        $this->movementService = new PopulationMovementService();
        $this->temporaryHouseholds = new TemporaryResidenceHousehold();
    }

    public function index(): void
    {
        $this->requirePermission('citizen', 'read');
        $this->ok($this->citizens->paginate($this->personFilters()));
    }

    public function temporaryResidence(): void
    {
        $this->requirePermission('citizen', 'read');
        $filters = $this->personFilters();
        $filters['residencyStatus'] = 'TEMPORARY';
        if (empty($filters['temporaryResidenceStatus'])) {
            $filters['temporaryResidenceStatus'] = 'ACTIVE';
        }
        $this->ok($this->citizens->paginate($filters));
    }

    public function temporaryResidenceHouseholds(): void
    {
        $this->requirePermission('citizen', 'read');
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') {
            $this->ok(['items' => $this->temporaryHouseholds->searchHouseholds($q)]);
        }
        $this->ok($this->temporaryHouseholds->grouped($_GET));
    }

    public function temporaryResidenceHousehold(string $id): void
    {
        $this->requirePermission('citizen', 'read');
        $row = $this->temporaryHouseholds->household((int) $id);
        $row ? $this->ok($row) : $this->fail('Không tìm thấy hộ gia đình', 404);
    }

    public function registerTemporaryResidenceHousehold(): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $input = (array) $this->input();
        try {
            $changes = $this->temporaryHouseholds->register(
                (int) ($input['household_id'] ?? 0),
                (array) ($input['citizen_ids'] ?? []),
                $this->nullableDate($input['start_date'] ?? null),
                $this->nullableDate($input['end_date'] ?? null),
                (array) ($input['expected'] ?? []),
                array_map('intval', (array) ($input['overwrite_citizen_ids'] ?? [])),
                (int) $user['id']
            );
        } catch (TemporaryResidenceConflictException $error) {
            Response::json(['ok' => false, 'success' => false, 'message' => $error->getMessage(), 'conflicts' => $error->conflicts], 409);
        } catch (\RuntimeException $error) {
            $this->fail($error->getMessage(), 422);
        }
        $this->audit($user, 'citizen', 'TEMPORARY_HOUSEHOLD_REGISTER', 'Đăng ký tạm trú cả hộ', (int) ($input['household_id'] ?? 0), [
            'household_id' => (int) ($input['household_id'] ?? 0), 'citizen_ids' => array_map('intval', (array) ($input['citizen_ids'] ?? [])),
            'overwrite_citizen_ids' => array_map('intval', (array) ($input['overwrite_citizen_ids'] ?? [])), 'changes' => $changes, 'count' => count($changes),
        ]);
        $this->ok(['changes' => $changes, 'count' => count($changes)]);
    }

    public function extendTemporaryResidenceHousehold(): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $input = (array) $this->input();
        try {
            $changes = $this->temporaryHouseholds->extend(
                (int) ($input['household_id'] ?? 0), (array) ($input['citizen_ids'] ?? []),
                (string) ($input['end_date'] ?? ''), (array) ($input['expected'] ?? []),
                array_map('intval', (array) ($input['assign_null_end_citizen_ids'] ?? [])), (int) $user['id']
            );
        } catch (TemporaryResidenceConflictException $error) {
            Response::json(['ok' => false, 'success' => false, 'message' => $error->getMessage(), 'conflicts' => $error->conflicts], 409);
        } catch (\RuntimeException $error) {
            $this->fail($error->getMessage(), 422);
        }
        $this->audit($user, 'citizen', 'TEMPORARY_HOUSEHOLD_EXTEND', 'Gia hạn tạm trú cả hộ', (int) ($input['household_id'] ?? 0), [
            'household_id' => (int) ($input['household_id'] ?? 0), 'citizen_ids' => array_map('intval', (array) ($input['citizen_ids'] ?? [])),
            'changes' => $changes, 'count' => count($changes),
        ]);
        $this->ok(['changes' => $changes, 'count' => count($changes)]);
    }

    private function nullableDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }

    public function temporaryAbsence(): void
    {
        $this->requirePermission('citizen', 'read');
        $filters = $this->personFilters();
        $filters['presenceStatus'] = 'AWAY';
        $this->ok($this->citizens->paginate($filters));
    }

    public function show(string $id): void
    {
        $this->requirePermission('citizen', 'read');
        $row = $this->citizens->find((int) $id);
        if ($row) $row['related_summary'] = $this->summary->person((int) $id);
        $row ? $this->ok($row) : $this->fail('Không tìm thấy nhân khẩu', 404);
    }

    public function store(): void
    {
        $user = $this->requirePermission('citizen', 'create');
        $input = $this->input();
        $householdKey = trim((string) ($input['householdId'] ?? $input['householdCode'] ?? $input['household_id'] ?? $input['household_code'] ?? ''));
        if ($householdKey === '') $this->fail('Vui lòng chọn hộ gia đình từ danh sách', 422);
        $this->requireInputFields((array) $input, ['fullName' => 'Họ và tên', 'dateOfBirth' => 'Ngày sinh']);
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $row = $this->citizens->create($input, (int) $user['id']);
            $this->movementService->afterCitizenCreated($row, $input, (int) $user['id']);
            $row = $this->citizens->find((int) $row['id']) ?: $row;
            $this->citizens->syncHeadPhoneToHousehold($row, (int) $user['id']);
            $this->audit($user, 'citizen', 'create', 'Tạo nhân khẩu và ghi biến động dân cư', $row['id'], ['before' => null, 'after' => $row]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $this->ok($row);
    }

    public function update(string $id): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $input = $this->input();
        $presenceOnly = array_keys($input) === ['presence_status'];
        if ($presenceOnly && !in_array($input['presence_status'], ['AT_HOME', 'AWAY'], true)) {
            $this->fail('Vui lòng chọn Ở nhà hoặc Đi vắng.', 422);
        }
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $before = $this->citizens->findForUpdate((int) $id);
            if (!$before) {
                $db->rollBack();
                $this->fail('Không tìm thấy nhân khẩu', 404);
            }
            if ($presenceOnly) {
                if (($before['life_status'] ?? '') === 'DECEASED'
                    || ($before['residency_status'] ?? '') === 'TRANSFERRED_OUT'
                    || ($before['presence_status'] ?? '') === 'MOVED_OUT') {
                    $db->rollBack();
                    $this->fail('Hồ sơ này không còn thuộc danh sách nhân khẩu hiện tại.', 409);
                }
                $this->citizens->updatePresenceStatus((int) $id, $input['presence_status'], (int) $user['id']);
                $row = $before;
                $row['presence_status'] = $input['presence_status'];
            } else {
                $row = $this->citizens->update((int) $id, $input, (int) $user['id']);
            }
            $this->movementService->afterCitizenUpdated($before, $row, $input, (int) $user['id']);
            $row = $this->citizens->find((int) $id) ?: $row;
            if (array_key_exists('phone', $input)) {
                $this->citizens->syncHeadPhoneToHousehold($row, (int) $user['id'], true);
            }
            $this->audit($user, 'citizen', 'update', 'Cập nhật nhân khẩu', $id, ['before' => $before, 'after' => $row]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $this->ok($row);
    }

    public function updateHealthInsurance(string $id): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $coverage = $this->input('has_health_insurance');
        $expiry = $this->input('health_insurance_end_date');
        if (!in_array($coverage, [0, 1], true)) {
            $this->fail('Vui lòng chọn có hoặc không có BHYT.', 422);
        }
        if ($expiry !== null && ($coverage !== 1 || !is_string($expiry)
            || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $expiry, $date)
            || !checkdate((int) $date[2], (int) $date[3], (int) $date[1]))) {
            $this->fail('Ngày hết hạn BHYT không hợp lệ.', 422);
        }
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $before = $this->citizens->findForUpdate((int) $id);
            if (!$before) {
                $db->rollBack();
                $this->fail('Không tìm thấy nhân khẩu', 404);
            }
            $row = $this->citizens->updateHealthInsurance($before, $coverage, $expiry, (int) $user['id']);
            if ((int) $row['has_health_insurance'] !== $coverage || ($expiry !== null && $row['health_insurance_end_date'] !== $expiry)) {
                $db->rollBack();
                $this->fail('Có hồ sơ BHYT đang áp dụng. Hãy mở hồ sơ nhân khẩu để rà soát trước khi cập nhật.', 409);
            }
            $this->audit($user, 'citizen', 'update', 'Cập nhật BHYT', $id, ['before' => $before, 'after' => $row]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $this->ok(['id' => (int) $row['id'], 'has_health_insurance' => (int) $row['has_health_insurance'], 'health_insurance_end_date' => $row['health_insurance_end_date']]);
    }

    public function addPhone(string $id): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $phone = $this->input('phone');
        if (!is_string($phone)) $this->fail('Vui lòng nhập số điện thoại.', 422);
        $phone = preg_replace('/[\s().-]+/', '', trim($phone));
        if (str_starts_with($phone, '+84')) $phone = '0' . substr($phone, 3);
        if (!preg_match('/^0[0-9]{9,10}$/D', $phone) || trim($phone, '0') === '') {
            $this->fail('Nhập số điện thoại hợp lệ, từ 10 đến 11 chữ số và bắt đầu bằng 0 hoặc +84.', 422);
        }
        $this->addMissingProfileField($id, $user, 'phone', $phone, 'số điện thoại');
    }

    public function addOccupation(string $id): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $input = $this->input('occupation');
        $occupation = is_string($input) ? trim($input) : '';
        if ($occupation === '' || mb_strlen($occupation, 'UTF-8') > 120 || preg_match('/[\x00-\x1F\x7F]/', $occupation)) {
            $this->fail('Nhập nghề nghiệp từ 1 đến 120 ký tự.', 422);
        }
        $this->addMissingProfileField($id, $user, 'occupation', $occupation, 'nghề nghiệp');
    }

    private function addMissingProfileField(string $id, array $user, string $field, string $value, string $label): void
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $before = $this->citizens->findForUpdate((int) $id);
            if (!$before) {
                $db->rollBack();
                $this->fail('Không tìm thấy nhân khẩu.', 404);
            }
            $previous = trim((string) ($before[$field] ?? ''));
            if ($previous !== '' && $previous !== $value) {
                $db->rollBack();
                $this->fail('Hồ sơ đã có ' . $label . '. Hãy mở hồ sơ nhân khẩu để sửa.', 409);
            }
            if ($previous !== $value) {
                $this->citizens->updateProfileField((int) $id, $field, $value, (int) $user['id']);
                $this->audit($user, 'citizen', 'update', 'Bổ sung ' . $label, $id, [
                    'before' => [$field => $before[$field] ?? null],
                    'after' => [$field => $value],
                ]);
            }
            if ($field === 'phone') {
                $before['phone'] = $value;
                $this->citizens->syncHeadPhoneToHousehold($before, (int) $user['id']);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $this->ok(['id' => (int) $id, $field => $value]);
    }

    public function destroy(string $id): void
    {
        $user = $this->requirePermission('citizen', 'delete');
        $before = $this->citizens->find((int) $id);
        $this->movementService->markCitizenMovedOut((int) $id, $this->input(), (int) $user['id']);
        $after = $this->citizens->find((int) $id);
        $this->audit($user, 'citizen', 'delete', 'Chuyển nhân khẩu khỏi dân cư hiện tại', $id, ['before' => $before, 'after' => $after]);
        $this->ok(['id' => (int) $id]);
    }

    public function restore(string $id): void
    {
        $user = $this->requirePermission('citizen', 'update');
        $before = $this->citizens->find((int) $id);
        $this->citizens->restore((int) $id, (int) $user['id']);
        $after = $this->citizens->find((int) $id);
        $this->audit($user, 'citizen', 'update', 'Khôi phục nhân khẩu', $id, ['before' => $before, 'after' => $after]);
        $this->ok(['id' => (int) $id]);
    }

    public function bulkDelete(): void
    {
        $user = $this->requirePermission('citizen', 'delete');
        $ids = (array) $this->input('ids', []);
        $deleted = $this->movementService->markCitizensMovedOut($ids, $this->input(), (int) $user['id']);
        $this->audit($user, 'citizen', 'delete', 'Chuyển hàng loạt nhân khẩu khỏi dân cư hiện tại', null, ['ids' => array_values(array_map('intval', $ids)), 'deleted' => $deleted, 'before' => 'bulk_citizens']);
        $this->ok(['success' => $deleted, 'errors' => []]);
    }

    private function personFilters(): array
    {
        $filters = [
            'page' => $this->query('page', 1),
            'pageSize' => $this->query('pageSize', 20),
            'search' => $this->query('search', $this->query('q', '')),
            'status' => $this->query('status', $this->query('life_status', $this->query('lifeStatus', ''))),
            'lifeStatus' => $this->query('lifeStatus', $this->query('life_status', $this->query('status', ''))),
            'presenceStatus' => $this->query('presenceStatus', $this->query('presence_status', '')),
            'residencyStatus' => $this->query('residencyStatus', $this->query('residency_status', '')),
            'temporaryResidenceStatus' => $this->query('temporaryResidenceStatus', $this->query('temporary_residence_status', '')),
            'temporaryResidenceEndFrom' => $this->query('temporaryResidenceEndFrom', $this->query('temporary_residence_end_from', '')),
            'temporaryResidenceEndTo' => $this->query('temporaryResidenceEndTo', $this->query('temporary_residence_end_to', '')),
            'householdId' => $this->query('householdId', $this->query('householdCode', '')),
            'household_type' => $this->queryAny('household_type', ['householdType', 'category']),
            'gender' => $this->query('gender', ''),
            'healthInsuranceActual' => $this->query('healthInsuranceActual', $this->query('health_insurance_actual', '')),
            'healthInsuranceCoverage' => $this->query('healthInsuranceCoverage', ''),
            'healthInsuranceSchool' => $this->query('healthInsuranceSchool', ''),
            'healthInsuranceCategory' => $this->query('healthInsuranceCategory', $this->query('health_insurance_category', '')),
            'area_code' => $this->queryAny('area_code', ['areaCode']),
            'ageFrom' => $this->query('ageFrom', $this->query('age_from', '')),
            'ageTo' => $this->query('ageTo', $this->query('age_to', '')),
            'birthYearFrom' => $this->validatedBirthYear('birthYearFrom', ['birth_year_from']),
            'birthYearTo' => $this->validatedBirthYear('birthYearTo', ['birth_year_to']),
            'policyAlert' => $this->query('policyAlert', $this->query('policy_alert', '')),
            'policyReviewAlert' => $this->query('policyReviewAlert', $this->query('policy_review_alert', '')),
            'policyReviewResult' => $this->query('policyReviewResult', $this->query('policy_review_result', '')),
            'healthInsuranceExpiry' => $this->query('healthInsuranceExpiry', $this->query('health_insurance_expiry', $this->query('bhytExpiry', $this->query('bhyt_expiry', '')))),
            'socialAssistanceReceiving' => $this->query('socialAssistanceReceiving', $this->query('social_assistance_receiving', '')),
            'ethnicity' => $this->query('ethnicity', ''),
            'religion' => $this->query('religion', ''),
            'occupation' => $this->query('occupation', ''),
            'maritalStatus' => $this->query('maritalStatus', $this->query('marital_status', '')),
            'educationLevel' => $this->query('educationLevel', $this->query('education_level', '')),
            'workplace' => $this->query('workplace', ''),
            'nationality' => $this->query('nationality', ''),
            'bloodType' => $this->query('bloodType', $this->query('blood_type', '')),
            'includeHistorical' => $this->query('includeHistorical', $this->query('include_historical', '')),
        ];

        foreach (self::FLAG_FILTERS as $field => $aliases) {
            $filters[$field] = $this->queryAny($field, $aliases);
        }

        $from = $filters['birthYearFrom'] === '' ? null : (int) $filters['birthYearFrom'];
        $to = $filters['birthYearTo'] === '' ? null : (int) $filters['birthYearTo'];
        if ($from !== null && $to !== null && $from > $to) $this->fail('Năm sinh từ không được lớn hơn năm sinh đến.', 422);

        return $filters;
    }

    private function validatedBirthYear(string $primary, array $aliases): string
    {
        $value = $this->queryAny($primary, $aliases);
        if ($value === '') return '';
        if (!preg_match('/^\d{4}$/', $value)) $this->fail('Năm sinh không hợp lệ.', 422);
        $year = (int) $value;
        $currentYear = (int) date('Y');
        if ($year < 1900 || $year > $currentYear) $this->fail('Năm sinh không hợp lệ.', 422);
        return (string) $year;
    }

    private function queryAny(string $primary, array $aliases): string
    {
        $value = $this->query($primary, null);
        if ($value !== null) return trim((string) $value);
        foreach ($aliases as $alias) {
            $value = $this->query($alias, null);
            if ($value !== null) return trim((string) $value);
        }
        return '';
    }
}

