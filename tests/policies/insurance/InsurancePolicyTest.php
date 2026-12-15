<?php

use App\Policies\InsurancePolicy;
use App\Services\HealthInsuranceDefaultService;

policy_test('InsurancePolicy assigns a student occupation without assigning one at age 70', function (): void {
    $today = new DateTimeImmutable(PolicyTestMatrix::BASE_DATE, new DateTimeZone('Asia/Ho_Chi_Minh'));

    policy_assert_same(InsurancePolicy::STUDENT_OCCUPATION, InsurancePolicy::defaultOccupationForDateOfBirth('2009-01-01', $today), 'Student academic age must keep BHYT occupation default.');
    policy_assert_same(null, InsurancePolicy::defaultOccupationForDateOfBirth('1956-07-29', $today), 'Age 70 alone must not assign a default occupation.');
    policy_assert_same(null, InsurancePolicy::defaultOccupationForDateOfBirth('1967-07-29', $today), 'Working-age citizen must not receive BHYT occupation default.');
});

policy_test('InsurancePolicy uses confirmed coverage for older citizens', function (): void {
    policy_assert_same(1, InsurancePolicy::defaultForLaborOccupation(InsurancePolicy::STUDENT_OCCUPATION), 'Student occupation must default to BHYT.');
    policy_assert_same(null, InsurancePolicy::defaultForLaborOccupation(InsurancePolicy::ELDERLY_OCCUPATION), 'An elderly occupation alone must not record BHYT.');
    policy_assert_same(null, InsurancePolicy::defaultForLaborOccupation('nguoi cao tuoi 70+'), 'A legacy elderly occupation alone must not record BHYT.');
    $today = new DateTimeImmutable(PolicyTestMatrix::BASE_DATE, new DateTimeZone('Asia/Ho_Chi_Minh'));
    $citizen = ['date_of_birth' => '1956-07-28', 'health_insurance_group' => 'Người cao tuổi'];
    policy_assert_false(InsurancePolicy::hasIndefiniteHealthInsurance($citizen, $today), 'The citizen must have confirmed enrollment.');
    $citizen['has_health_insurance'] = 1;
    policy_assert_false(InsurancePolicy::hasIndefiniteHealthInsurance($citizen, $today), 'A policy group label alone must not confirm indefinite coverage.');
    policy_assert_true(InsurancePolicy::hasIndefiniteHealthInsurance($citizen + ['health_insurance_policy_confirmed' => 1], $today),
        'A citizen aged 70 with confirmed enrollment in the elderly group must retain indefinite BHYT.');
    policy_assert_same(null, InsurancePolicy::defaultForLaborOccupation('Lao dong'), 'Normal labor occupation must not default to BHYT.');
    policy_assert_same('', InsurancePolicy::normalize(null), 'Empty occupation normalization must stay empty.');
});

policy_test('InsurancePolicy SQL predicates remain backward compatible', function (): void {
    policy_assert_same('COALESCE(c.has_health_insurance,0)=1', InsurancePolicy::enrolledConditionSql('c'), 'Enrolled SQL must remain stable.');
    policy_assert_same('COALESCE(c.has_health_insurance,0)=0', InsurancePolicy::missingConditionSql('c'), 'Missing SQL must remain stable.');
    policy_assert_same('(COALESCE(c.has_health_insurance,0)=1 AND (c.health_insurance_end_date IS NULL OR c.health_insurance_end_date >= CURDATE()))', InsurancePolicy::effectiveConditionSql('c'), 'Effective SQL must remain stable.');
    policy_assert_same('COALESCE(c.has_health_insurance,0)=1 AND c.health_insurance_end_date IS NOT NULL AND c.health_insurance_end_date < CURDATE()', InsurancePolicy::expiredConditionSql('c'), 'Expired SQL must remain stable.');
    policy_assert_same('COALESCE(c.has_health_insurance,0)=1 AND c.health_insurance_end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)', InsurancePolicy::expiringConditionSql('c'), 'Expiring SQL must remain stable.');
});

policy_test('InsurancePolicy compatibility facade remains stable', function (): void {
    $today = new DateTimeImmutable(PolicyTestMatrix::BASE_DATE, new DateTimeZone('Asia/Ho_Chi_Minh'));

    policy_assert_same(InsurancePolicy::ELDERLY_OCCUPATION, HealthInsuranceDefaultService::ELDERLY_OCCUPATION, 'Facade elderly constant must delegate to InsurancePolicy.');
    policy_assert_same(InsurancePolicy::eligibleOccupations(), HealthInsuranceDefaultService::eligibleOccupations(), 'Facade occupation list must match InsurancePolicy.');
    policy_assert_same(InsurancePolicy::defaultOccupationForDateOfBirth('1956-07-29', $today), HealthInsuranceDefaultService::defaultOccupationForDateOfBirth('1956-07-29', $today), 'Facade DOB default must match InsurancePolicy.');
    policy_assert_same(InsurancePolicy::defaultForLaborOccupation('hoc sinh'), HealthInsuranceDefaultService::defaultForLaborOccupation('hoc sinh'), 'Facade occupation default must match InsurancePolicy.');
});

policy_test('A recorded disability card can be open-ended without treating every disability record as insured', function (): void {
    $citizen = ['date_of_birth' => '1990-10-12', 'disabled_person' => 1];
    policy_assert_false(InsurancePolicy::hasIndefiniteHealthInsurance($citizen), 'Disability status alone does not establish enrollment.');
    $card = $citizen + ['has_health_insurance' => 1, 'health_insurance_group' => InsurancePolicy::DISABILITY_GROUP];
    policy_assert_true(InsurancePolicy::hasIndefiniteHealthInsurance($card), 'An enrolled disability card without an end date is open-ended at any age.');
    policy_assert_false(InsurancePolicy::hasIndefiniteHealthInsurance($card + ['health_insurance_end_date' => '2026-12-31']), 'An explicit card end date still applies.');
    policy_assert_true(in_array(InsurancePolicy::DISABILITY_GROUP, \App\Models\Citizen::healthInsuranceGroups(), true), 'The citizen editor exposes the disability group.');
});

policy_test('Grade one coverage follows the child card and ends next December', function (): void {
    foreach (['2020-05-19'=>'2026-10-01', '2020-10-15'=>'2026-11-01', '2020-12-25'=>'2027-01-01'] as $birth=>$start) {
        policy_assert_same([$start,'2027-12-31'], InsurancePolicy::schoolCardPeriod($birth,'2026-01-01','2026-12-31'), 'Annual entry cohort');
    }
    policy_assert_same(['2026-10-01','2027-12-31'], InsurancePolicy::schoolCardPeriod('2020-05-19','2026-10-01','2027-12-31'), 'Manual 15 months');
    policy_assert_same(['2026-01-01','2026-12-31'], InsurancePolicy::schoolCardPeriod('2019-05-19','2026-01-01','2026-12-31'), 'Older pupil');
    policy_assert_same(null, InsurancePolicy::schoolCardPeriod('2021-05-19','2026-01-01','2026-12-31'), 'Younger child');
});
