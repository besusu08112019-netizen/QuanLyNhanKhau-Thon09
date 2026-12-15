<?php

namespace App\Models;

use App\Core\BaseModel;
use App\Policies\AgePolicy;
use App\Policies\InsurancePolicy;
use App\Services\StudentStatusService;

final class Report extends BaseModel
{
    private ?PopulationStatistics $statistics = null;

    private const MERITORIOUS_POLICY_COLUMNS = [
        'martyr_relative',
        'wounded_soldier',
        'sick_soldier',
        'chemical_warfare_victim',
        'imprisoned_resistance_activist',
        'youth_volunteer',
        'resistance_hero',
        'revolutionary_activist',
    ];

    private const CITIZEN_FLAG_COLUMNS = [
        'has_health_insurance',
        'party_member',
        'youth_union_member',
        'women_union_member',
        'farmers_union_member',
        'veterans_union_member',
        'elderly_union_member',
        'meritorious_person',
        'martyr_relative',
        'wounded_soldier',
        'sick_soldier',
        'chemical_warfare_victim',
        'imprisoned_resistance_activist',
        'youth_volunteer',
        'resistance_hero',
        'revolutionary_activist',
        'disabled_person',
        'social_assistance',
        'employed',
        'unemployed',
        'freelance_labor',
        'out_province_labor',
        'foreign_labor',
        'not_attending_school',
        'pupil',
        'student',
        'retired',
    ];

    public static function canonicalType(string $type): string
    {
        return match ($type) {
            'household', 'households' => 'household',
            'away-for-work-households', 'away_for_work_households' => 'away-for-work-households',
            'settled-elsewhere-households', 'settled_elsewhere_households' => 'settled-elsewhere-households',
            'household-business', 'household_business', 'business-households' => 'household-business',
            'household-business-establishments' => 'household-business-establishments',
            'household-business-households', 'household-business-by-household', 'business-households-by-household' => 'household-business-households',
            'household-business-production', 'production-households', 'business-production' => 'household-business-production',
            'household-business-trade', 'business-trade', 'trade-households' => 'household-business-trade',
            'household-business-sector', 'business-sector' => 'household-business-sector',
            'household-business-status', 'business-status' => 'household-business-status',
            'household-business-gis', 'business-gis' => 'household-business-gis',
            'household-business-ocop', 'business-ocop' => 'household-business-ocop',
            'household-business-food-safety', 'business-food-safety' => 'household-business-food-safety',
            'household-business-social-insurance', 'business-social-insurance' => 'household-business-social-insurance',
            'household-business-economic-type', 'business-economic-type' => 'household-business-economic-type',
            'household-business-scale', 'business-scale' => 'household-business-scale',
            'household-business-product', 'business-product' => 'household-business-product',
            'livestock', 'livestock-list' => 'livestock',
            'livestock-by-type', 'livestock-type' => 'livestock-by-type',
            'livestock-vaccinated' => 'livestock-vaccinated',
            'livestock-unvaccinated' => 'livestock-unvaccinated',
            'livestock-disease' => 'livestock-disease',
            'livestock-pig-farms' => 'livestock-pig-farms',
            'livestock-pig-sow' => 'livestock-pig-sow',
            'livestock-pig-meat' => 'livestock-pig-meat',
            'livestock-pig-sow-and-meat' => 'livestock-pig-sow-and-meat',
            'rural-clean-water', 'rural_clean_water', 'clean-water', 'clean_water' => 'rural-clean-water',
            'rural-clean-water-detail', 'clean-water-detail' => 'rural-clean-water-detail',
            'rural-clean-water-standard', 'clean-water-standard' => 'rural-clean-water-standard',
            'rural-clean-water-not-standard', 'rural-clean-water-unknown', 'clean-water-not-standard', 'clean-water-unknown' => 'rural-clean-water-not-standard',
            'rural-clean-water-non-compliant', 'clean-water-non-compliant' => 'rural-clean-water-non-compliant',
            'rural-clean-water-hygienic', 'clean-water-hygienic' => 'rural-clean-water-hygienic',
            'rural-clean-water-centralized', 'clean-water-centralized' => 'rural-clean-water-centralized',
            'rural-clean-water-household-scale', 'clean-water-household-scale' => 'rural-clean-water-household-scale',
            'defense-security', 'defense_security', 'defense-security-summary' => 'defense-security',
            'defense-security-nvqs', 'nvqs', 'military-service' => 'defense-security-nvqs',
            'defense-security-upcoming-registration' => 'defense-security-upcoming-registration',
            'defense-security-registration-age' => 'defense-security-registration-age',
            'defense-security-unregistered' => 'defense-security-unregistered',
            'defense-security-preliminary' => 'defense-security-preliminary',
            'defense-security-medical' => 'defense-security-medical',
            'defense-security-eligible' => 'defense-security-eligible',
            'defense-security-deferred' => 'defense-security-deferred',
            'defense-security-exempt' => 'defense-security-exempt',
            'defense-security-selected' => 'defense-security-selected',
            'defense-security-enlisted' => 'defense-security-enlisted',
            'defense-security-active-service' => 'defense-security-active-service',
            'defense-security-discharged' => 'defense-security-discharged',
            'defense-security-militia', 'militia' => 'defense-security-militia',
            'defense-security-antt', 'defense-security-security-force', 'security-force' => 'defense-security-antt',
            'defense-security-security-records' => 'defense-security-security-records',
            'defense-security-incidents' => 'defense-security-incidents',
            'party-members', 'party_members', 'party_member', 'party-member', 'party-member-list', 'party', 'dang-vien' => 'party-members',
            'party-members-branch' => 'party-members-branch',
            'party-members-age' => 'party-members-age',
            'party-members-gender' => 'party-members-gender',
            'party-members-position' => 'party-members-position',
            'party-members-official' => 'party-members-official',
            'party-members-probationary' => 'party-members-probationary',
            'party-members-status' => 'party-members-status',
            'farmers-union', 'farmers_union', 'farmers_union_member', 'hoi-nong-dan' => 'farmers-union',
            'women-union', 'women_union', 'women_union_member', 'hoi-phu-nu' => 'women-union',
            'veterans-union', 'veterans_union', 'veterans_union_member', 'hoi-cuu-chien-binh' => 'veterans-union',
            'youth-union', 'youth_union', 'youth_union_member', 'doan-vien', 'doan-thanh-nien' => 'youth-union',
            'vehicles', 'vehicles-list', 'vehicle-list' => 'vehicles',
            'vehicles-by-type', 'vehicle-type' => 'vehicles-by-type',
            'vehicles-missing-plate', 'vehicle-missing-plate' => 'vehicles-missing-plate',
            'vehicles-expired-inspection', 'vehicle-expired-inspection' => 'vehicles-expired-inspection',
            'vehicles-expired-insurance', 'vehicle-expired-insurance' => 'vehicles-expired-insurance',
            'contributions', 'contribution-campaigns', 'household-contributions' => 'contributions',
            'contributions-summary' => 'contributions-summary',
            'contributions-list', 'contributions-household-list' => 'contributions-list',
            'contributions-households', 'contributions-by-household' => 'contributions-households',
            'contributions-collection', 'contributions-signature', 'contributions-signatures' => 'contributions-collection',
            'contributions-population' => 'contributions-population',
            'contributions-financial', 'contributions-finance' => 'contributions-financial',
            'contributions-exempt', 'contributions-exemptions' => 'contributions-exempt',
            'contributions-detail', 'contributions-campaign-detail' => 'contributions-detail',
            'contributions-by-contribution', 'contributions-by-campaign' => 'contributions-by-contribution',
            'contributions-partial' => 'contributions-partial',
            'contributions-year-summary' => 'contributions-year-summary',
            'contributions-paid' => 'contributions-paid',
            'contributions-unpaid', 'contributions-debt' => 'contributions-unpaid',
            'contributions-unpaid-list' => 'contributions-unpaid-list',
            'agricultural-land', 'agricultural_land', 'agricultural-land-list' => 'agricultural-land',
            'agricultural-land-village', 'agricultural-land-summary' => 'agricultural-land-village',
            'agricultural-land-zone', 'agricultural-land-by-zone' => 'agricultural-land-zone',
            'agricultural-land-year', 'agricultural-land-by-year' => 'agricultural-land-year',
            'agricultural-land-year-compare', 'agricultural-land-year-comparison', 'agricultural-land-compare', 'agricultural-land-comparison' => 'agricultural-land-year-compare',
            'agriculture', 'agriculture-list' => 'agriculture',
            'agriculture-parcels' => 'agriculture-parcels',
            'agriculture-producers' => 'agriculture-producers',
            'agriculture-area' => 'agriculture-area',
            'agriculture-crop' => 'agriculture-crop',
            'agriculture-season' => 'agriculture-season',
            'agriculture-production' => 'agriculture-production',
            'agriculture-revenue' => 'agriculture-revenue',
            'agriculture-damage' => 'agriculture-damage',
            'houses', 'houses-list', 'house-list' => 'houses',
            'houses-degraded', 'house-degraded' => 'houses-degraded',
            'houses-temporary', 'house-temporary' => 'houses-temporary',
            'houses-fire-risk', 'house-fire-risk' => 'houses-fire-risk',
            'houses-missing-gps', 'house-missing-gps' => 'houses-missing-gps',
            'houses-business', 'house-business' => 'houses-business',
            'house-structures', 'houses-structures' => 'house-structures',
            'public-assets', 'public_assets', 'public-assets-list', 'public-asset-list' => 'public-assets',
            'public-assets-located', 'public-assets-gps' => 'public-assets-located',
            'public-assets-missing-gps', 'public-assets-unlocated' => 'public-assets-missing-gps',
            'public-assets-inventory', 'public-asset-inventory' => 'public-assets-inventory',
            'gis', 'gis-households' => 'gis',
            'gis-located' => 'gis-located',
            'gis-unlocated', 'gis-missing' => 'gis-unlocated',
            'digital-profile', 'digital-profiles' => 'digital-profile',
            'profile-complete' => 'profile-complete',
            'profile-missing-photo' => 'profile-missing-photo',
            'profile-missing-documents' => 'profile-missing-documents',
            'profile-incomplete' => 'profile-incomplete',
            'population', 'citizen', 'citizens' => 'population',
            'temporary-residence', 'temporary_residence', 'temporary' => 'temporary-residence',
            'temporary-absence', 'temporary_absence', 'absence' => 'temporary-absence',
            'births', 'birth' => 'births',
            'deaths', 'death' => 'deaths',
            'migration', 'movement', 'movement-summary' => 'migration',
            'gender' => 'gender',
            'age' => 'age',
            'residency' => 'residency',
            'health-insurance', 'health_insurance', 'has_health_insurance', 'bhyt', 'bao-hiem-y-te' => 'health-insurance',
            'health-insurance-missing', 'bhyt-missing', 'bhyt-chua-tham-gia' => 'health-insurance-missing',
            'health-insurance-expiring', 'bhyt-expiring', 'bhyt-sap-het-han' => 'health-insurance-expiring',
            'health-insurance-expired', 'bhyt-expired', 'bhyt-het-han' => 'health-insurance-expired',
            'health-insurance-household', 'bhyt-household' => 'health-insurance-household',
            'health-insurance-area', 'bhyt-area' => 'health-insurance-area',
            'policy-subjects', 'policy_subjects', 'doi-tuong-chinh-sach' => 'policy-subjects',
            'elderly-union', 'elderly_union', 'elderly_union_member', 'hoi-nguoi-cao-tuoi' => 'elderly-union',
            'meritorious-people', 'meritorious', 'meritorious_person', 'nguoi-co-cong' => 'meritorious-people',
            'disabled-people', 'disabled', 'disabled_person', 'disability', 'nguoi-khuyet-tat' => 'disabled-people',
            'labor', 'labour', 'lao-dong' => 'labor',
            'elderly', 'nguoi-cao-tuoi' => 'elderly',
            'children', 'tre-em' => 'children',
            'poor-households', 'poor_households', 'poor', 'ho-ngheo' => 'poor-households',
            'near-poor-households', 'near_poor_households', 'near_poor', 'ho-can-ngheo' => 'near-poor-households',
            'special' => 'special',
            default => 'summary',
        };
    }

    public function build(string $type, array $filters = []): array
    {
        return match (self::canonicalType($type)) {
            'household' => $this->householdReport($filters),
            'away-for-work-households' => $this->awayForWorkHouseholdsReport($filters),
            'settled-elsewhere-households' => $this->settledElsewhereHouseholdsReport($filters),
            'household-business' => (new \App\Models\HouseholdBusiness())->report('all', $filters),
            'household-business-establishments' => (new \App\Models\HouseholdBusiness())->report('establishments', $filters),
            'household-business-households' => (new \App\Models\HouseholdBusiness())->report('household_summary', $filters),
            'household-business-production' => (new \App\Models\HouseholdBusiness())->report('production', $filters),
            'household-business-trade' => (new \App\Models\HouseholdBusiness())->report('business', $filters),
            'household-business-sector' => (new \App\Models\HouseholdBusiness())->report('sector', $filters),
            'household-business-status' => (new \App\Models\HouseholdBusiness())->report('status', $filters),
            'household-business-gis' => (new \App\Models\HouseholdBusiness())->report('gis', $filters),
            'household-business-ocop' => (new \App\Models\HouseholdBusiness())->report('ocop', $filters),
            'household-business-food-safety' => (new \App\Models\HouseholdBusiness())->report('food_safety', $filters),
            'household-business-social-insurance' => (new \App\Models\HouseholdBusiness())->report('social_insurance', $filters),
            'household-business-economic-type' => (new \App\Models\HouseholdBusiness())->report('economic_type', $filters),
            'household-business-scale' => (new \App\Models\HouseholdBusiness())->report('scale', $filters),
            'household-business-product' => (new \App\Models\HouseholdBusiness())->report('product', $filters),
            'livestock' => (new \App\Models\Livestock())->report('all', $filters),
            'livestock-by-type' => (new \App\Models\Livestock())->report('by_type', $filters),
            'livestock-vaccinated' => (new \App\Models\Livestock())->report('vaccinated', $filters),
            'livestock-unvaccinated' => (new \App\Models\Livestock())->report('unvaccinated', $filters),
            'livestock-disease' => (new \App\Models\Livestock())->report('disease', $filters),
            'livestock-pig-farms' => (new \App\Models\Livestock())->report('pig_farms', $filters),
            'livestock-pig-sow' => (new \App\Models\Livestock())->report('pig_sow', $filters),
            'livestock-pig-meat' => (new \App\Models\Livestock())->report('pig_meat', $filters),
            'livestock-pig-sow-and-meat' => (new \App\Models\Livestock())->report('pig_sow_and_meat', $filters),
            'rural-clean-water' => (new \App\Models\RuralCleanWater())->report('summary', $filters),
            'rural-clean-water-detail' => (new \App\Models\RuralCleanWater())->report('detail', $filters),
            'rural-clean-water-standard' => (new \App\Models\RuralCleanWater())->report('standard', $filters),
            'rural-clean-water-not-standard' => (new \App\Models\RuralCleanWater())->report('not_standard', $filters),
            'rural-clean-water-non-compliant' => (new \App\Models\RuralCleanWater())->report('non_compliant', $filters),
            'rural-clean-water-hygienic' => (new \App\Models\RuralCleanWater())->report('hygienic', $filters),
            'rural-clean-water-centralized' => (new \App\Models\RuralCleanWater())->report('centralized', $filters),
            'rural-clean-water-household-scale' => (new \App\Models\RuralCleanWater())->report('household_scale', $filters),
            'defense-security' => (new \App\Models\DefenseSecurity())->report('summary', $filters),
            'defense-security-nvqs' => (new \App\Models\DefenseSecurity())->report('nvqs', $filters),
            'defense-security-upcoming-registration' => (new \App\Models\DefenseSecurity())->report('upcoming_registration', $filters),
            'defense-security-registration-age' => (new \App\Models\DefenseSecurity())->report('registration_age', $filters),
            'defense-security-unregistered' => (new \App\Models\DefenseSecurity())->report('unregistered', $filters),
            'defense-security-preliminary' => (new \App\Models\DefenseSecurity())->report('preliminary', $filters),
            'defense-security-medical' => (new \App\Models\DefenseSecurity())->report('medical', $filters),
            'defense-security-eligible' => (new \App\Models\DefenseSecurity())->report('eligible', $filters),
            'defense-security-deferred' => (new \App\Models\DefenseSecurity())->report('deferred', $filters),
            'defense-security-exempt' => (new \App\Models\DefenseSecurity())->report('exempt', $filters),
            'defense-security-selected' => (new \App\Models\DefenseSecurity())->report('selected', $filters),
            'defense-security-enlisted' => (new \App\Models\DefenseSecurity())->report('enlisted', $filters),
            'defense-security-active-service' => (new \App\Models\DefenseSecurity())->report('active_service', $filters),
            'defense-security-discharged' => (new \App\Models\DefenseSecurity())->report('discharged', $filters),
            'defense-security-militia' => (new \App\Models\DefenseSecurity())->report('militia', $filters),
            'defense-security-antt' => (new \App\Models\DefenseSecurity())->report('security_force', $filters),
            'defense-security-security-records' => (new \App\Models\DefenseSecurity())->report('security_records', $filters),
            'defense-security-incidents' => (new \App\Models\DefenseSecurity())->report('incidents', $filters),
            'party-members' => (new \App\Models\PartyMember())->report('all', $filters),
            'party-members-branch' => (new \App\Models\PartyMember())->report('branch', $filters),
            'party-members-age' => (new \App\Models\PartyMember())->report('age', $filters),
            'party-members-gender' => (new \App\Models\PartyMember())->report('gender', $filters),
            'party-members-position' => (new \App\Models\PartyMember())->report('position', $filters),
            'party-members-official' => (new \App\Models\PartyMember())->report('official', $filters),
            'party-members-probationary' => (new \App\Models\PartyMember())->report('probationary', $filters),
            'party-members-status' => (new \App\Models\PartyMember())->report('status', $filters),
            'farmers-union' => $this->associationReport('FARMERS_UNION', $filters),
            'women-union' => $this->associationReport('WOMEN_UNION', $filters),
            'veterans-union' => $this->associationReport('VETERANS_UNION', $filters),
            'youth-union' => $this->associationReport('YOUTH_UNION', $filters),
            'vehicles' => (new \App\Models\Vehicle())->report('all', $filters),
            'vehicles-by-type' => (new \App\Models\Vehicle())->report('by_type', $filters),
            'vehicles-missing-plate' => (new \App\Models\Vehicle())->report('missing_plate', $filters),
            'vehicles-expired-inspection' => (new \App\Models\Vehicle())->report('expired_inspection', $filters),
            'vehicles-expired-insurance' => (new \App\Models\Vehicle())->report('expired_insurance', $filters),
            'contributions' => (new \App\Models\HouseholdContribution())->report('all', $filters),
            'contributions-summary' => (new \App\Models\HouseholdContribution())->report('summary', $filters),
            'contributions-list' => (new \App\Models\HouseholdContribution())->report('list', $filters),
            'contributions-households' => (new \App\Models\HouseholdContribution())->report('households', $filters),
            'contributions-collection' => (new \App\Models\HouseholdContribution())->report('collection', $filters),
            'contributions-population' => (new \App\Models\HouseholdContribution())->report('population', $filters),
            'contributions-financial' => (new \App\Models\HouseholdContribution())->report('finance', $filters),
            'contributions-exempt' => (new \App\Models\HouseholdContribution())->report('exemptions', $filters),
            'contributions-detail' => (new \App\Models\HouseholdContribution())->report('detail', $filters),
            'contributions-by-contribution' => (new \App\Models\HouseholdContribution())->report('by_contribution', $filters),
            'contributions-partial' => (new \App\Models\HouseholdContribution())->report('partial', $filters),
            'contributions-year-summary' => (new \App\Models\HouseholdContribution())->report('year-summary', $filters),
            'contributions-paid' => (new \App\Models\HouseholdContribution())->report('paid', $filters),
            'contributions-unpaid' => (new \App\Models\HouseholdContribution())->report('unpaid', $filters),
            'contributions-unpaid-list' => (new \App\Models\HouseholdContribution())->report('unpaid-list', $filters),
            'agricultural-land' => (new \App\Models\AgriculturalLandZone())->report('all', $filters),
            'agricultural-land-village' => (new \App\Models\AgriculturalLandZone())->report('village', $filters),
            'agricultural-land-zone' => (new \App\Models\AgriculturalLandZone())->report('zone', $filters),
            'agricultural-land-year' => (new \App\Models\AgriculturalLandZone())->report('year', $filters),
            'agricultural-land-year-compare' => (new \App\Models\AgriculturalLandZone())->report('year_compare', $filters),
            'agriculture' => (new \App\Models\AgricultureProduction())->report('all', $filters),
            'agriculture-parcels' => (new \App\Models\AgricultureProduction())->report('all', $filters),
            'agriculture-producers' => (new \App\Models\AgricultureProduction())->report('producer', $filters),
            'agriculture-area' => (new \App\Models\AgricultureProduction())->report('area', $filters),
            'agriculture-crop' => (new \App\Models\AgricultureProduction())->report('crop', $filters),
            'agriculture-season' => (new \App\Models\AgricultureProduction())->report('season', $filters),
            'agriculture-production' => (new \App\Models\AgricultureProduction())->report('production', $filters),
            'agriculture-revenue' => (new \App\Models\AgricultureProduction())->report('revenue', $filters),
            'agriculture-damage' => (new \App\Models\AgricultureProduction())->report('damage', $filters),
            'houses' => (new \App\Models\House())->report('all', $filters),
            'houses-degraded' => (new \App\Models\House())->report('degraded', $filters),
            'houses-temporary' => (new \App\Models\House())->report('temporary', $filters),
            'houses-fire-risk' => (new \App\Models\House())->report('high_fire_risk', $filters),
            'houses-missing-gps' => (new \App\Models\House())->report('missing_gps', $filters),
            'houses-business' => (new \App\Models\House())->report('business_usage', $filters),
            'house-structures' => (new \App\Models\House())->report('structures', $filters),
            'public-assets' => (new \App\Models\PublicAsset())->report('all', $filters),
            'public-assets-located' => (new \App\Models\PublicAsset())->report('located', $filters),
            'public-assets-missing-gps' => (new \App\Models\PublicAsset())->report('missing_gps', $filters),
            'public-assets-inventory' => (new \App\Models\PublicAsset())->report('inventory', $filters),
            'gis' => $this->gisReport($filters),
            'gis-located' => $this->gisReport($filters, 'located'),
            'gis-unlocated' => $this->gisReport($filters, 'unlocated'),
            'digital-profile' => $this->digitalProfileReport($filters),
            'profile-complete' => $this->digitalProfileReport($filters, 'complete'),
            'profile-missing-photo' => $this->digitalProfileReport($filters, 'missing_photo'),
            'profile-missing-documents' => $this->digitalProfileReport($filters, 'missing_documents'),
            'profile-incomplete' => $this->digitalProfileReport($filters, 'incomplete'),
            'population' => $this->populationReport($filters),
            'temporary-residence' => $this->temporaryResidenceReport($filters),
            'temporary-absence' => $this->temporaryAbsenceReport($filters),
            'births' => $this->birthReport($filters),
            'deaths' => $this->deathReport($filters),
            'migration' => $this->migrationReport($filters),
            'gender' => $this->groupedCitizenReport($filters, 'gender', 'Giới tính'),
            'age' => $this->ageReport($filters),
            'residency' => $this->groupedCitizenReport($filters, 'residency_status', 'Tình trạng cư trú'),
            'health-insurance' => $this->healthInsuranceReport($filters),
            'health-insurance-missing' => $this->healthInsuranceListReport('missing', $filters),
            'health-insurance-expiring' => $this->healthInsuranceListReport('expiring', $filters),
            'health-insurance-expired' => $this->healthInsuranceListReport('expired', $filters),
            'health-insurance-household' => $this->healthInsuranceHouseholdReport($filters),
            'health-insurance-area' => $this->healthInsuranceAreaReport($filters),
            'policy-subjects' => (new \App\Models\PolicySubject())->report($filters),
            'elderly-union' => $this->flagCitizenReport('Báo cáo Hội viên Hội Người cao tuổi', 'elderly_union_member', 'Hội viên Hội Người cao tuổi', $filters),
            'meritorious-people' => $this->meritoriousCitizenReport($filters),
            'disabled-people' => $this->flagCitizenReport('Báo cáo Người khuyết tật', 'disabled_person', 'Người khuyết tật', $filters),
            'labor' => $this->laborReport($filters),
            'elderly' => $this->ageRangeReport('Báo cáo Người cao tuổi', AgePolicy::STATISTICAL_ELDERLY_MIN_AGE, null, $filters),
            'children' => $this->ageRangeReport('Báo cáo Trẻ em', null, AgePolicy::CHILD_MAX_INCLUSIVE_AGE, $filters),
            'poor-households' => $this->householdCategoryReport('Báo cáo Hộ nghèo', 'poor', $filters),
            'near-poor-households' => $this->householdCategoryReport('Báo cáo Hộ cận nghèo', 'near_poor', $filters),
            'special' => $this->specialHouseholdReport($filters),
            default => $this->summaryReport($filters),
        };
    }

    private function associationReport(string $organizationCode, array $filters): array
    {
        $filters['organization_code'] = $organizationCode;
        return (new \App\Models\AssociationMembership())->report($filters);
    }

    public function summaryReport(array $filters = []): array
    {
        [$citizenWhere, $citizenParams] = $this->citizenWhere($filters);
        [$householdWhere, $householdParams] = $this->householdWhere($filters);
        $citizens = $this->fetchOne("SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN gender='Nam' THEN 1 ELSE 0 END),0) AS male, COALESCE(SUM(CASE WHEN gender='Nữ' THEN 1 ELSE 0 END),0) AS female, COALESCE(SUM(CASE WHEN residency_status='TEMPORARY' THEN 1 ELSE 0 END),0) AS temporary, COALESCE(SUM(CASE WHEN presence_status='AWAY' THEN 1 ELSE 0 END),0) AS away, COALESCE(SUM(CASE WHEN " . AgePolicy::childConditionSql('c') . " THEN 1 ELSE 0 END),0) AS children, COALESCE(SUM(CASE WHEN " . AgePolicy::statisticalElderlyConditionSql('c') . " THEN 1 ELSE 0 END),0) AS elderly" . $this->flagSelects('c') . " FROM citizens c INNER JOIN households h ON h.id=c.household_id $citizenWhere", $citizenParams) ?: [];
        $meritoriousHouseholdExpr = $this->meritoriousHouseholdExists('h');
        $disabledHouseholdExpr = $this->disabledHouseholdExists('h');
        $policySubjectHouseholdExpr = $this->policySubjectHouseholdExists('h');
        $activePovertyTypeExpr = $this->activePovertyTypeExpr('h');
        $poorHouseholdExpr = '(h.poor_household=1 OR ' . $this->activePovertyRecordExists('h', 'POOR') . ')';
        $nearPoorHouseholdExpr = '(h.near_poor_household=1 OR ' . $this->activePovertyRecordExists('h', 'NEAR_POOR') . ')';
        $policyHouseholdExpr = '(' . $policySubjectHouseholdExpr . ' OR ' . $meritoriousHouseholdExpr . ' OR ' . $disabledHouseholdExpr . ')';
        $households = $this->fetchOne("SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN $meritoriousHouseholdExpr THEN 1 ELSE 0 END),0) AS meritorious, COALESCE(SUM(CASE WHEN $poorHouseholdExpr THEN 1 ELSE 0 END),0) AS poor, COALESCE(SUM(CASE WHEN $nearPoorHouseholdExpr THEN 1 ELSE 0 END),0) AS near_poor, COALESCE(SUM(CASE WHEN $disabledHouseholdExpr THEN 1 ELSE 0 END),0) AS disabled, COALESCE(SUM(CASE WHEN $policyHouseholdExpr THEN 1 ELSE 0 END),0) AS policy, COALESCE(SUM(CASE WHEN NOT $poorHouseholdExpr AND NOT $nearPoorHouseholdExpr AND NOT " . $this->activePovertyRecordExists('h') . " AND NOT $policyHouseholdExpr THEN 1 ELSE 0 END),0) AS normal FROM households h $householdWhere", $householdParams) ?: [];
        $total = max(1, (int) ($citizens['total'] ?? 0));
        $healthInsurance = (new Dashboard())->healthInsuranceStats($filters);
        $rows = [
            ['Tổng số hộ', (int) ($households['total'] ?? 0)],
            ['Tổng số nhân khẩu', (int) ($citizens['total'] ?? 0)],
            ['Nam', (int) ($citizens['male'] ?? 0)],
            ['Nữ', (int) ($citizens['female'] ?? 0)],
            ['Tạm trú', (int) ($citizens['temporary'] ?? 0)],
            ['Tạm vắng', (int) ($citizens['away'] ?? 0)],
            ['BHYT còn hiệu lực', $this->healthInsuranceCoveredText($healthInsurance)],
            ['BHYT hết hạn', $healthInsurance['coverage_expired']],
            ['BHYT chờ xác minh', $healthInsurance['pending']],
            ['Chưa ghi nhận thẻ BHYT', $healthInsurance['not_recorded']],
            ['Tỷ lệ bao phủ BHYT', $this->percentValue($healthInsurance['coverage_percent'])],
            ['Đảng viên', $this->countPercent($citizens, 'party_member', $total)],
            ['Đoàn viên', $this->countPercent($citizens, 'youth_union_member', $total)],
            ['Hội viên Hội Phụ nữ', $this->countPercent($citizens, 'women_union_member', $total)],
            ['Hội viên Hội Nông dân', $this->countPercent($citizens, 'farmers_union_member', $total)],
            ['Hội viên Hội Cựu chiến binh', $this->countPercent($citizens, 'veterans_union_member', $total)],
            ['Hội viên Hội Người cao tuổi', $this->countPercent($citizens, 'elderly_union_member', $total)],
            ['Người có công', $this->countPercent($citizens, 'meritorious_person', $total)],
            ['Thương binh', $this->countPercent($citizens, 'wounded_soldier', $total)],
            ['Bệnh binh', $this->countPercent($citizens, 'sick_soldier', $total)],
            ['Thân nhân liệt sĩ', $this->countPercent($citizens, 'martyr_relative', $total)],
            ['Người hoạt động kháng chiến bị nhiễm chất độc hóa học', $this->countPercent($citizens, 'chemical_warfare_victim', $total)],
            ['Người hoạt động kháng chiến bị địch bắt tù, đày', $this->countPercent($citizens, 'imprisoned_resistance_activist', $total)],
            ['Thanh niên xung phong', $this->countPercent($citizens, 'youth_volunteer', $total)],
            ['Anh hùng LLVTND / Anh hùng Lao động thời kỳ kháng chiến', $this->countPercent($citizens, 'resistance_hero', $total)],
            ['Người hoạt động cách mạng', $this->countPercent($citizens, 'revolutionary_activist', $total)],
            ['Người khuyết tật', $this->countPercent($citizens, 'disabled_person', $total)],
            ['Đang hưởng trợ cấp xã hội', $this->countPercent($citizens, 'social_assistance', $total)],
            ['Có việc làm', $this->countPercent($citizens, 'employed', $total)],
            ['Thất nghiệp', $this->countPercent($citizens, 'unemployed', $total)],
            ['Lao động tự do', $this->countPercent($citizens, 'freelance_labor', $total)],
            ['Lao động ngoài tỉnh', $this->countPercent($citizens, 'out_province_labor', $total)],
            ['Lao động nước ngoài', $this->countPercent($citizens, 'foreign_labor', $total)],
            ['Trẻ em', (int) ($citizens['children'] ?? 0) . ' (' . $this->percent((int) ($citizens['children'] ?? 0), $total) . ')'],
            ['Người cao tuổi', (int) ($citizens['elderly'] ?? 0) . ' (' . $this->percent((int) ($citizens['elderly'] ?? 0), $total) . ')'],
            ['Hộ nghèo', (int) ($households['poor'] ?? 0)],
            ['Hộ cận nghèo', (int) ($households['near_poor'] ?? 0)],
            ['Hộ chính sách', (int) ($households['policy'] ?? 0)],
            ['Hộ có công', (int) ($households['meritorious'] ?? 0)],
            ['Hộ bình thường', (int) ($households['normal'] ?? 0)],
            ['Hộ có người khuyết tật', (int) ($households['disabled'] ?? 0)],
        ];
        return $this->table('Báo cáo tổng hợp', ['Chỉ tiêu', 'Số lượng / Tỷ lệ'], $rows, $filters);
    }

    public function householdReport(array $filters = []): array
    {
        [$where, $params] = $this->householdWhere($filters);
        $headNameExpr = $this->currentHeadNameExpression('h');
        $meritoriousHouseholdExpr = $this->meritoriousHouseholdExists('h');
        $disabledHouseholdExpr = $this->disabledHouseholdExists('h');
        $policySubjectHouseholdExpr = $this->policySubjectHouseholdExists('h');
        $activePovertyTypeExpr = $this->activePovertyTypeExpr('h');
        $rows = $this->fetchAll("SELECT h.household_code, $headNameExpr AS head_citizen_name, h.address, h.phone, COALESCE(v.total_members,0) AS members, COALESCE(v.at_home_count,0) AS at_home, COALESCE(v.away_count,0) AS away, $meritoriousHouseholdExpr AS meritorious_policy, $disabledHouseholdExpr AS disabled_policy, $policySubjectHouseholdExpr AS policy_subject_household, $activePovertyTypeExpr AS active_poverty_type, h.poor_household, h.near_poor_household, h.note FROM households h LEFT JOIN v_household_member_counts v ON v.household_id=h.id $where ORDER BY h.household_code", $params);
        return $this->table('Danh sách hộ dân', ['Mã hộ','Chủ hộ','Địa chỉ','Số điện thoại','Nhân khẩu','Ở nhà','Đi vắng','Diện hộ'], array_map(fn($r) => [$r['household_code'], $this->reportHeadName($r['head_citizen_name'] ?? null), $r['address'], $r['phone'], (int) $r['members'], (int) $r['at_home'], (int) $r['away'], $this->householdCategories($r)], $rows), $filters);
    }

    public function settledElsewhereHouseholdsReport(array $filters = []): array
    {
        $filters['householdStatus'] = 'settled_elsewhere';
        [$where, $params] = $this->householdWhere($filters);
        $citizenCondition = $this->activeCitizenCondition('c');
        $rows = $this->fetchAll("SELECT h.id, h.household_code, h.head_citizen_name, h.address, h.current_residence_place, h.phone, h.residence_note, h.note, COUNT(c.id) AS total_members, COALESCE(SUM(CASE WHEN c.gender='Nam' THEN 1 ELSE 0 END),0) AS male_count, COALESCE(SUM(CASE WHEN c.gender='Nữ' THEN 1 ELSE 0 END),0) AS female_count FROM households h LEFT JOIN v_household_member_counts v ON v.household_id=h.id LEFT JOIN citizens c ON c.household_id=h.id AND $citizenCondition $where GROUP BY h.id, h.household_code, h.head_citizen_name, h.address, h.current_residence_place, h.phone, h.residence_note, h.note ORDER BY h.household_code", $params);
        $body = array_map(fn($r) => [
            $r['household_code'],
            $r['head_citizen_name'],
            $r['address'],
            $r['current_residence_place'],
            (int) ($r['total_members'] ?? 0),
            (int) ($r['male_count'] ?? 0),
            (int) ($r['female_count'] ?? 0),
            $r['phone'],
            $r['residence_note'] ?: $r['note'],
        ], $rows);
        return $this->table('BÁO CÁO HỘ DÂN SINH SỐNG ỔN ĐỊNH Ở NƠI KHÁC', ['Mã hộ','Chủ hộ','Địa chỉ tại thôn','Nơi đang sinh sống','Tổng nhân khẩu','Nam','Nữ','SĐT','Ghi chú'], $body, $filters);
    }

    public function awayForWorkHouseholdsReport(array $filters = []): array
    {
        $filters['householdStatus'] = 'away_for_work';
        [$where, $params] = $this->householdWhere($filters);
        $headNameExpr = $this->currentHeadNameExpression('h');
        $rows = $this->fetchAll("SELECT h.household_code, $headNameExpr AS head_citizen_name, h.address, h.area_code, h.current_residence_place, h.residence_started_at, h.residence_expected_return_at, h.phone, h.residence_note, COALESCE(v.total_members,0) AS total_members, COALESCE(v.at_home_count,0) AS at_home, COALESCE(v.away_count,0) AS away FROM households h LEFT JOIN v_household_member_counts v ON v.household_id=h.id AND v.village_id=h.village_id $where ORDER BY h.area_code, h.household_code", $params);
        $body = array_map(fn($r) => [$r['household_code'], $r['head_citizen_name'], $r['area_code'], $r['address'], $r['current_residence_place'], (int) $r['total_members'], (int) $r['at_home'], (int) $r['away'], $this->date($r['residence_started_at']), $this->date($r['residence_expected_return_at']), $r['phone'], $r['residence_note']], $rows);
        return $this->table('BÁO CÁO HỘ ĐI LÀM ĂN XA', ['Mã hộ','Chủ hộ','Khu','Địa chỉ tại thôn','Nơi đang sinh sống','Tổng nhân khẩu','Ở nhà','Đi vắng','Từ ngày','Dự kiến về','SĐT','Ghi chú'], $body, $filters);
    }

    public function populationReport(array $filters = []): array { return $this->citizenListReport('Danh sách nhân khẩu', $filters, true); }
    public function temporaryResidenceReport(array $filters = []): array { $filters['residencyStatus'] = 'TEMPORARY'; return $this->citizenListReport('Danh sách tạm trú', $filters); }
    public function temporaryAbsenceReport(array $filters = []): array { $filters['presenceStatus'] = 'AWAY'; return $this->citizenListReport('Danh sách tạm vắng', $filters); }
    public function birthReport(array $filters = []): array { return $this->movementDetailReport('Báo cáo khai sinh', ['BIRTH'], $filters); }
    public function deathReport(array $filters = []): array { return $this->movementDetailReport('Báo cáo khai tử', ['DEATH'], $filters); }
    public function migrationReport(array $filters = []): array { return $this->movementDetailReport('Báo cáo biến động dân cư', ['BIRTH', 'DEATH', 'MOVE_IN', 'MOVE_OUT', 'TEMPORARY_RESIDENCE', 'TEMPORARY_ABSENCE', 'OTHER'], $filters); }

    public function groupedCitizenReport(array $filters, string $field, string $label): array
    {
        [$where, $params] = $this->citizenWhere($filters);
        $fieldSql = $field === 'residency_status' ? "CASE c.residency_status WHEN 'TEMPORARY' THEN 'Tạm trú' ELSE 'Thường trú' END" : "COALESCE(NULLIF(c.$field,''),'Khác')";
        $rows = $this->fetchAll("SELECT $fieldSql AS label, COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id $where GROUP BY label ORDER BY label", $params);
        return $this->table('Báo cáo theo ' . mb_strtolower($label), [$label, 'Số lượng'], array_map(fn($r) => [$r['label'], (int) $r['total']], $rows), $filters);
    }

    public function ageReport(array $filters = []): array
    {
        [$where, $params] = $this->citizenWhere($filters);
        $ageSql = AgePolicy::ageSql('c');
        $rows = $this->fetchAll("SELECT CASE WHEN $ageSql <= " . AgePolicy::AGE_BAND_0_5_MAX . " THEN '0-5 tuổi' WHEN $ageSql <= " . AgePolicy::AGE_BAND_6_14_MAX . " THEN '6-14 tuổi' WHEN $ageSql <= " . AgePolicy::AGE_BAND_15_17_MAX . " THEN '15-17 tuổi' WHEN $ageSql <= " . AgePolicy::AGE_BAND_18_59_MAX . " THEN '18-59 tuổi' ELSE 'Từ 60 tuổi trở lên' END AS label, COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id $where GROUP BY label ORDER BY MIN($ageSql)", $params);
        return $this->table('Báo cáo theo độ tuổi', ['Độ tuổi', 'Số lượng'], array_map(fn($r) => [$r['label'], (int) $r['total']], $rows), $filters);
    }

    public function specialHouseholdReport(array $filters = []): array
    {
        [$where, $params] = $this->householdWhere($filters);
        $meritoriousHouseholdExpr = $this->meritoriousHouseholdExists('h');
        $disabledHouseholdExpr = $this->disabledHouseholdExists('h');
        $policySubjectHouseholdExpr = $this->policySubjectHouseholdExists('h');
        $activePovertyTypeExpr = $this->activePovertyTypeExpr('h');
        $where .= " AND ($meritoriousHouseholdExpr OR $disabledHouseholdExpr OR $policySubjectHouseholdExpr OR h.poor_household=1 OR h.near_poor_household=1)";
        $rows = $this->fetchAll("SELECT h.household_code, h.head_citizen_name, h.address, h.phone, $meritoriousHouseholdExpr AS meritorious_policy, $disabledHouseholdExpr AS disabled_policy, $policySubjectHouseholdExpr AS policy_subject_household, $activePovertyTypeExpr AS active_poverty_type, h.poor_household, h.near_poor_household, h.note FROM households h $where ORDER BY h.household_code", $params);
        return $this->table('Danh sách người có công, hộ nghèo, cận nghèo, khuyết tật', ['Mã hộ','Chủ hộ','Địa chỉ','Số điện thoại','Diện hộ'], array_map(fn($r) => [$r['household_code'], $r['head_citizen_name'], $r['address'], $r['phone'], $this->householdCategories($r)], $rows), $filters);
    }

    public function householdCategoryReport(string $title, string $category, array $filters = []): array
    {
        $filters['category'] = $category;
        return $this->householdReport($filters + ['reportTitle' => $title]);
    }

    public function flagCitizenReport(string $title, string $column, string $label, array $filters = []): array
    {
        if (!$this->columnExists('citizens', $column)) return $this->table($title, ['Chỉ tiêu', 'Số lượng'], [[$label, '0 (0%)']], $filters);
        [$where, $params] = $this->citizenWhere($filters);
        $total = (int) ($this->fetchOne("SELECT COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id $where", $params)['total'] ?? 0);
        $rows = $this->fetchAll("SELECT h.household_code, c.citizen_code, c.full_name, c.gender, c.date_of_birth, c.identity_number, c.phone FROM citizens c INNER JOIN households h ON h.id=c.household_id $where AND c.$column=1 ORDER BY h.household_code, c.full_name", $params);
        $headers = ['Mã hộ','Mã nhân khẩu','Họ tên','Giới tính','Ngày sinh','CCCD','Số điện thoại'];
        $body = [["Tổng $label", count($rows) . ' / ' . $total . ' (' . $this->percent(count($rows), max(1, $total)) . ')']];
        foreach ($rows as $r) $body[] = [$r['household_code'], $r['citizen_code'], $r['full_name'], $r['gender'], $this->date($r['date_of_birth']), $r['identity_number'], $r['phone']];
        return $this->table($title, $headers, $body, $filters);
    }

    public function meritoriousCitizenReport(array $filters = []): array
    {
        [$where, $params] = $this->citizenWhere($filters);
        $condition = $this->meritoriousCitizenExpression('c');
        $title = 'Báo cáo Người có công';
        if ($condition === '0=1') return $this->table($title, ['Chỉ tiêu', 'Số lượng'], [['Người có công', '0 (0%)']], $filters);
        $total = (int) ($this->fetchOne("SELECT COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id $where", $params)['total'] ?? 0);
        $rows = $this->fetchAll("SELECT h.household_code, c.citizen_code, c.full_name, c.gender, c.date_of_birth, c.identity_number, c.phone FROM citizens c INNER JOIN households h ON h.id=c.household_id $where AND $condition ORDER BY h.household_code, c.full_name", $params);
        $headers = ['Mã hộ','Mã nhân khẩu','Họ tên','Giới tính','Ngày sinh','CCCD','Số điện thoại'];
        $body = [['Tổng Người có công', count($rows) . ' / ' . $total . ' (' . $this->percent(count($rows), max(1, $total)) . ')']];
        foreach ($rows as $r) $body[] = [$r['household_code'], $r['citizen_code'], $r['full_name'], $r['gender'], $this->date($r['date_of_birth']), $r['identity_number'], $r['phone']];
        return $this->table($title, $headers, $body, $filters);
    }

    public function healthInsuranceReport(array $filters = []): array
    {
        (new Citizen())->ensureHealthInsuranceSchema();
        $stats = (new Dashboard())->healthInsuranceStats($filters);
        $rows = [
            ['Tổng số nhân khẩu', $stats['total']],
            ['Còn hiệu lực', $this->healthInsuranceCoveredText($stats)],
            ['Đã hết hạn', $stats['coverage_expired']],
            ['Chờ xác minh', $stats['pending']],
            ['Chưa ghi nhận thẻ', $stats['not_recorded']],
            ['Có kỳ chờ hiệu lực', $stats['future']],
            ['Tỷ lệ còn hiệu lực', $this->percentValue($stats['coverage_percent'])],
        ];
        return $this->table('Báo cáo Bảo hiểm y tế', ['Chỉ tiêu', 'Số lượng / Tỷ lệ'], $rows, $filters);
    }

    public function healthInsuranceListReport(string $mode, array $filters = []): array
    {
        (new Citizen())->ensureHealthInsuranceSchema();
        [$where, $params] = $this->citizenWhere($filters);
        $hasColumn = $this->columnExists('citizens', 'has_health_insurance');
        $endColumn = $this->columnExists('citizens', 'health_insurance_end_date');
        if ($mode === 'missing') $where .= ' AND ' . $this->statistics()->healthInsuranceCoverageStatusSql('c') . " = 'not_recorded'";
        if ($mode === 'expired') $where .= ' AND ' . $this->statistics()->healthInsuranceCoverageStatusSql('c') . " = 'expired'";
        if ($mode === 'expiring') $where .= ' AND ' . InsurancePolicy::expiringConditionSql('c', $hasColumn, $endColumn);
        $senior = InsurancePolicy::seniorCategorySql('c');
        $group = InsurancePolicy::SENIOR_GROUP;
        $rows = $this->fetchAll("SELECT h.household_code, h.area_code, c.citizen_code, c.full_name, c.gender, c.date_of_birth, c.identity_number, c.health_insurance_number, CASE WHEN $senior AND c.has_health_insurance=1 THEN '$group' ELSE c.health_insurance_group END AS health_insurance_group, c.health_insurance_end_date, c.health_insurance_facility FROM citizens c INNER JOIN households h ON h.id=c.household_id $where ORDER BY h.household_code, c.full_name", $params);
        $title = [
            'missing' => 'Danh sách chưa ghi nhận thẻ BHYT',
            'expired' => 'Danh sách BHYT đã hết hạn',
            'expiring' => 'Danh sách BHYT sắp hết hạn 30 ngày',
        ][$mode] ?? 'Danh sách BHYT';
        return $this->table($title, ['Mã hộ','Khu vực','Mã nhân khẩu','Họ tên','Giới tính','Ngày sinh','CCCD','Số BHYT','Nhóm đối tượng','Hết hạn','Nơi KCB'], array_map(fn($r) => [$r['household_code'], $r['area_code'], $r['citizen_code'], $r['full_name'], $r['gender'], $this->date($r['date_of_birth']), $r['identity_number'], $r['health_insurance_number'], $r['health_insurance_group'], $this->date($r['health_insurance_end_date']), $r['health_insurance_facility']], $rows), $filters);
    }

    public function healthInsuranceHouseholdReport(array $filters = []): array
    {
        return $this->healthInsuranceGroupedReport($filters, false);
    }

    public function healthInsuranceAreaReport(array $filters = []): array
    {
        return $this->healthInsuranceGroupedReport($filters, true);
    }

    private function healthInsuranceGroupedReport(array $filters, bool $byArea): array
    {
        (new Citizen())->ensureHealthInsuranceSchema();
        [$where, $params] = $this->citizenWhere($filters);
        $status = $this->statistics()->healthInsuranceCoverageStatusSql('c');
        $future = $this->statistics()->healthInsuranceFutureSql('c');
        $fields = $byArea ? 'area' : 'household_id, household_code, head_citizen_name, area';
        $rows = $this->fetchAll("SELECT $fields, COUNT(*) AS total, SUM(coverage='effective') AS effective,
            SUM(coverage='expired') AS expired, SUM(coverage='pending') AS pending,
            SUM(coverage='not_recorded') AS not_recorded, SUM(future_period) AS future
            FROM (SELECT h.id AS household_id,h.household_code,h.head_citizen_name,
                COALESCE(NULLIF(h.area_code,''),'Chưa phân khu') AS area,$status AS coverage,
                CASE WHEN $future THEN 1 ELSE 0 END AS future_period
                FROM citizens c INNER JOIN households h ON h.id=c.household_id $where) coverage_rows
            GROUP BY $fields ORDER BY " . ($byArea ? 'area' : 'household_code'), $params);
        $titles = $byArea ? ['Khu vực'] : ['Mã hộ', 'Chủ hộ', 'Khu vực'];
        $body = array_map(fn($r) => array_merge($byArea ? [$r['area']] : [$r['household_code'], $r['head_citizen_name'], $r['area']],
            [(int) $r['total'], (int) $r['effective'], (int) $r['expired'], (int) $r['pending'], (int) $r['not_recorded'],
             (int) $r['future'], $this->percent((int) $r['effective'], max(1, (int) $r['total']))]), $rows);
        return $this->table($byArea ? 'Thống kê BHYT theo khu vực' : 'Thống kê BHYT theo hộ',
            array_merge($titles, ['Tổng nhân khẩu','Còn hiệu lực','Đã hết hạn','Chờ xác minh','Chưa ghi nhận thẻ','Có kỳ chờ hiệu lực','Tỷ lệ còn hiệu lực']),
            $body, $filters);
    }

    public function laborReport(array $filters = []): array
    {
        $columns = ['employed' => 'Có việc làm', 'unemployed' => 'Chưa có việc làm', 'not_attending_school' => 'Chưa đi học', 'pupil' => 'Học sinh', 'student' => 'Sinh viên', 'retired' => 'Nghỉ hưu', 'other' => 'Khác'];
        [$where, $params] = $this->citizenWhere($filters);
        $selects = ['c.occupation'];
        foreach (['employed','unemployed','not_attending_school','student','retired'] as $column) $selects[] = ($this->columnExists('citizens', $column) ? "c.$column" : '0') . " AS $column";
        $selects[] = 'CASE WHEN ' . StudentStatusService::studentSql('c') . ' THEN 1 ELSE 0 END AS pupil';
        $rows = $this->fetchAll('SELECT ' . implode(',', $selects) . " FROM citizens c INNER JOIN households h ON h.id=c.household_id $where", $params);
        $groups = array_fill_keys(array_keys($columns), 0);
        foreach ($rows as $row) $groups[$this->laborGroup($row)]++;
        $total = max(1, count($rows));
        $body = [];
        foreach ($columns as $column => $label) $body[] = [$label, ((int) ($groups[$column] ?? 0)) . ' (' . $this->percent((int) ($groups[$column] ?? 0), $total) . ')'];
        return $this->table('Báo cáo Lao động', ['Nhóm lao động','Số lượng / Tỷ lệ'], $body, $filters);
    }
    public function ageRangeReport(string $title, ?int $from, ?int $to, array $filters = []): array
    {
        [$where, $params] = $this->citizenWhere($filters);
        if ($from !== null) { $where .= ' AND ' . AgePolicy::ageSql('c') . ' >= :age_from_report'; $params['age_from_report'] = $from; }
        if ($to !== null) { $where .= ' AND ' . AgePolicy::ageSql('c') . ' <= :age_to_report'; $params['age_to_report'] = $to; }
        $rows = $this->fetchAll("SELECT h.household_code, c.citizen_code, c.full_name, c.gender, c.date_of_birth, c.identity_number, c.phone FROM citizens c INNER JOIN households h ON h.id=c.household_id $where ORDER BY c.date_of_birth, c.full_name", $params);
        return $this->table($title, ['Mã hộ','Mã nhân khẩu','Họ tên','Giới tính','Ngày sinh','CCCD','Số điện thoại'], array_map(fn($r) => [$r['household_code'], $r['citizen_code'], $r['full_name'], $r['gender'], $this->date($r['date_of_birth']), $r['identity_number'], $r['phone']], $rows), $filters);
    }

    public function movementReport(array $filters = []): array { return $this->migrationReport($filters); }

    private function citizenListReport(string $title, array $filters, bool $includeAddress = false): array
    {
        [$where, $params] = $this->citizenWhere($filters);
        $rows = $this->fetchAll("SELECT h.household_code, c.citizen_code, c.full_name, COALESCE(NULLIF(TRIM(c.current_address),''),h.address) AS effective_address, c.gender, c.date_of_birth, c.identity_number, c.relationship, c.father_name, c.mother_name, c.residency_status, c.presence_status, c.life_status, c.phone FROM citizens c INNER JOIN households h ON h.id=c.household_id $where ORDER BY h.household_code, CASE WHEN c.relationship='Chủ hộ' THEN 0 ELSE 1 END, c.full_name", $params);
        $headers = ['Mã hộ','Mã nhân khẩu','Họ tên','Giới tính','Ngày sinh','CCCD','Quan hệ','Họ tên bố','Họ tên mẹ','Cư trú','Hiện tại','Trạng thái','Số điện thoại'];
        $body = array_map(fn($r) => [$r['household_code'], $r['citizen_code'], $r['full_name'], $r['gender'], $this->date($r['date_of_birth']), $r['identity_number'], $r['relationship'], $r['father_name'] ?? '', $r['mother_name'] ?? '', $this->residency($r['residency_status']), $this->presence($r['presence_status']), $this->life($r['life_status']), $r['phone']], $rows);
        if ($includeAddress) {
            array_splice($headers, 3, 0, ['Địa chỉ']);
            foreach ($body as $index => &$row) array_splice($row, 3, 0, [(string) ($rows[$index]['effective_address'] ?? '')]);
            unset($row);
        }
        return $this->table($title, $headers, $body, $filters);
    }

    private function movementDetailReport(string $title, array $types, array $filters): array
    {
        $where = ['m.status <> "DELETED"']; $params = [];
        if ($types) { $placeholders = []; foreach ($types as $index => $type) { $key = 'type_' . $index; $placeholders[] = ':' . $key; $params[$key] = $type; } $where[] = 'm.type IN (' . implode(',', $placeholders) . ')'; }
        $dateFrom = trim((string) ($filters['dateFrom'] ?? '')); $dateTo = trim((string) ($filters['dateTo'] ?? ''));
        if ($dateFrom) { $where[] = 'DATE(m.effective_date) >= :date_from'; $params['date_from'] = $dateFrom; }
        if ($dateTo) { $where[] = 'DATE(m.effective_date) <= :date_to'; $params['date_to'] = $dateTo; }
        $sqlWhere = 'WHERE ' . implode(' AND ', $where);
        $rows = $this->fetchAll("SELECT m.type, m.effective_date, m.from_address, m.to_address, m.reason, m.document_number, c.full_name, c.identity_number, c.citizen_code, h.household_code FROM movements m INNER JOIN citizens c ON c.id=m.citizen_id LEFT JOIN households h ON h.id=m.household_id $sqlWhere ORDER BY m.effective_date DESC, m.id DESC", $params);
        return $this->table($title, ['Loại','Ngày','Mã hộ','Mã nhân khẩu','Họ tên','CCCD','Từ nơi','Đến nơi','Lý do','Số giấy tờ'], array_map(fn($r) => [$this->movement($r['type']), $this->date($r['effective_date']), $r['household_code'], $r['citizen_code'], $r['full_name'], $r['identity_number'], $r['from_address'], $r['to_address'], $r['reason'], $r['document_number']], $rows), $filters);
    }

    private function householdWhere(array $filters): array
    {
        $where = [$this->activeHouseholdCondition('h')]; $params = [];
        if (!empty($filters['dateFrom'])) { $where[] = 'DATE(h.created_at) >= :date_from'; $params['date_from'] = $filters['dateFrom']; }
        if (!empty($filters['dateTo'])) { $where[] = 'DATE(h.created_at) <= :date_to'; $params['date_to'] = $filters['dateTo']; }
        if (!empty($filters['householdStatus'])) {
            $status = $this->residenceStatus($filters['householdStatus']);
            if ($status !== null) {
                $where[] = $this->residenceStatusSql('h') . ' = :household_status';
                $params['household_status'] = $status;
            } else {
                $where[] = 'h.status = :household_status';
                $params['household_status'] = $filters['householdStatus'];
            }
        }
        $residenceStatus = $this->residenceStatus($filters['residenceStatus'] ?? $filters['residence_status'] ?? $filters['householdResidenceStatus'] ?? '');
        if ($residenceStatus !== null) {
            $where[] = $this->residenceStatusSql('h') . ' = :residence_status';
            $params['residence_status'] = $residenceStatus;
        }
        $category = $this->categoryKey($filters['householdCategory'] ?? $filters['household_category'] ?? $filters['household_type'] ?? $filters['householdType'] ?? $filters['category'] ?? '');
        if ($category) $this->addCategoryWhere($where, $params, $category);

        $areaCode = trim((string) ($filters['area_code'] ?? $filters['areaCode'] ?? $filters['area'] ?? ''));
        if ($areaCode !== '') { $where[] = 'h.area_code = :area_code'; $params['area_code'] = $areaCode; }

        $householdCode = trim((string) ($filters['householdCode'] ?? $filters['household_code'] ?? ''));
        if ($householdCode !== '') { $where[] = 'h.household_code LIKE :household_code'; $params['household_code'] = '%' . $householdCode . '%'; }

        $headName = trim((string) ($filters['headName'] ?? $filters['head_name'] ?? $filters['headCitizenName'] ?? ''));
        if ($headName !== '') {
            $where[] = $this->currentHeadNameExpression('h') . ' LIKE :head_name';
            $params['head_name'] = '%' . $headName . '%';
        }

        $activeCitizen = $this->activeCitizenCondition('report_member');
        $citizenSearch = trim((string) ($filters['citizen'] ?? $filters['citizenSearch'] ?? $filters['citizen_search'] ?? ''));
        if ($citizenSearch !== '') {
            $parts = ["report_member.full_name LIKE :citizen_search"];
            if ($this->columnExists('citizens', 'citizen_code')) $parts[] = "report_member.citizen_code LIKE :citizen_search";
            if ($this->columnExists('citizens', 'phone')) $parts[] = "report_member.phone LIKE :citizen_search";
            $where[] = "EXISTS (SELECT 1 FROM citizens report_member WHERE report_member.household_id=h.id AND report_member.village_id=h.village_id AND $activeCitizen AND (" . implode(' OR ', $parts) . '))';
            $params['citizen_search'] = '%' . $citizenSearch . '%';
        }

        $presenceStatus = strtoupper(trim((string) ($filters['presenceStatus'] ?? $filters['presence_status'] ?? '')));
        if ($presenceStatus === 'AT_HOME') {
            $where[] = "EXISTS (SELECT 1 FROM citizens report_member WHERE report_member.household_id=h.id AND report_member.village_id=h.village_id AND $activeCitizen AND COALESCE(report_member.presence_status,'AT_HOME')='AT_HOME')";
        } elseif ($presenceStatus === 'AWAY') {
            $where[] = "EXISTS (SELECT 1 FROM citizens report_member WHERE report_member.household_id=h.id AND report_member.village_id=h.village_id AND $activeCitizen)";
            $where[] = "NOT EXISTS (SELECT 1 FROM citizens report_member WHERE report_member.household_id=h.id AND report_member.village_id=h.village_id AND $activeCitizen AND COALESCE(report_member.presence_status,'AT_HOME')<>'AWAY')";
        } elseif ($presenceStatus === 'MOVED_OUT') {
            $historicalCitizen = $this->statistics()->historicalCitizenCondition('report_member');
            $where[] = "EXISTS (SELECT 1 FROM citizens report_member WHERE report_member.household_id=h.id AND report_member.village_id=h.village_id AND $historicalCitizen AND report_member.presence_status='MOVED_OUT')";
        }

        $gpsStatus = strtolower(trim((string) ($filters['gpsStatus'] ?? $filters['gps_status'] ?? '')));
        if ($gpsStatus !== '' && $this->columnExists('households', 'latitude') && $this->columnExists('households', 'longitude')) {
            if ($gpsStatus === 'located') $where[] = 'h.latitude IS NOT NULL AND h.longitude IS NOT NULL';
            if (in_array($gpsStatus, ['missing','unlocated'], true)) $where[] = '(h.latitude IS NULL OR h.longitude IS NULL)';
        }

        $digitalStatus = strtolower(trim((string) ($filters['digitalProfileStatus'] ?? $filters['digital_profile_status'] ?? '')));
        if ($digitalStatus !== '') {
            if (!$this->tableExists('file_attachments')) {
                $where[] = $digitalStatus === 'complete' ? '1=0' : '1=1';
            } else {
                $fileModule = $this->columnExists('file_attachments', 'entity_type')
                    ? "(report_file.module='household' OR report_file.entity_type='household')"
                    : "report_file.module='household'";
                $fileActive = $this->columnExists('file_attachments', 'status') ? " AND report_file.status='ACTIVE'" : '';
                $photoParts = [];
                if ($this->columnExists('file_attachments', 'file_type')) $photoParts[] = "report_file.file_type IN ('PHOTO','image','image/jpeg','image/png')";
                if ($this->columnExists('file_attachments', 'mime_type')) $photoParts[] = "report_file.mime_type LIKE 'image/%'";
                if ($this->columnExists('file_attachments', 'profile_section')) $photoParts[] = "report_file.profile_section LIKE '%photo%'";
                $photoExtra = $photoParts ? ' AND (' . implode(' OR ', $photoParts) . ')' : '';
                $hasDocument = "EXISTS (SELECT 1 FROM file_attachments report_file WHERE report_file.entity_id=h.id AND $fileModule$fileActive)";
                $hasPhoto = "EXISTS (SELECT 1 FROM file_attachments report_file WHERE report_file.entity_id=h.id AND $fileModule$fileActive$photoExtra)";
                if ($digitalStatus === 'complete') $where[] = "($hasDocument AND $hasPhoto)";
                if ($digitalStatus === 'incomplete') $where[] = "(NOT $hasDocument OR NOT $hasPhoto)";
            }
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function citizenWhere(array $filters): array
    {
        $isMovedOutFilter = ($filters['presenceStatus'] ?? '') === 'MOVED_OUT' || ($filters['residencyStatus'] ?? '') === 'TRANSFERRED_OUT';
        $where = $isMovedOutFilter
            ? [$this->statistics()->livingCitizenCondition('c'), $this->statistics()->historicalHouseholdCondition('h')]
            : [$this->activeCitizenCondition('c'), $this->activeHouseholdCondition('h')];
        $params = [];
        if (!empty($filters['householdStatus'])) {
            $status = $this->residenceStatus($filters['householdStatus']);
            if ($status !== null) {
                $where[] = $this->residenceStatusSql('h') . ' = :household_status';
                $params['household_status'] = $status;
            } else {
                $where[] = 'h.status = :household_status';
                $params['household_status'] = $filters['householdStatus'];
            }
        }
        $residenceStatus = $this->residenceStatus($filters['residenceStatus'] ?? $filters['residence_status'] ?? $filters['householdResidenceStatus'] ?? '');
        if ($residenceStatus !== null) {
            $where[] = $this->residenceStatusSql('h') . ' = :residence_status';
            $params['residence_status'] = $residenceStatus;
        }
        if (!empty($filters['dateFrom'])) { $where[] = 'DATE(c.created_at) >= :date_from'; $params['date_from'] = $filters['dateFrom']; }
        if (!empty($filters['dateTo'])) { $where[] = 'DATE(c.created_at) <= :date_to'; $params['date_to'] = $filters['dateTo']; }
        if (!empty($filters['residencyStatus'])) { $where[] = 'c.residency_status = :residency_status'; $params['residency_status'] = $filters['residencyStatus']; }
        if (!empty($filters['presenceStatus'])) { $where[] = 'c.presence_status = :presence_status'; $params['presence_status'] = $filters['presenceStatus']; }
        if (!empty($filters['lifeStatus'])) { $where[] = 'c.life_status = :life_status'; $params['life_status'] = $filters['lifeStatus']; }
        $category = $this->categoryKey($filters['householdCategory'] ?? $filters['household_category'] ?? $filters['household_type'] ?? $filters['householdType'] ?? $filters['category'] ?? '');
        if ($category) $this->addCategoryWhere($where, $params, $category);
        if (!empty($filters['gender'])) { $where[] = 'c.gender = :gender'; $params['gender'] = $filters['gender']; }
        if (!empty($filters['ageFrom'])) { $where[] = AgePolicy::ageSql('c') . ' >= :age_from'; $params['age_from'] = (int) $filters['ageFrom']; }
        if (!empty($filters['ageTo'])) { $where[] = AgePolicy::ageSql('c') . ' <= :age_to'; $params['age_to'] = (int) $filters['ageTo']; }
        if (!empty($filters['ethnicity'])) { $where[] = 'c.ethnicity LIKE :ethnicity'; $params['ethnicity'] = '%' . $filters['ethnicity'] . '%'; }
        if (!empty($filters['religion'])) { $where[] = 'c.religion LIKE :religion'; $params['religion'] = '%' . $filters['religion'] . '%'; }
        if (!empty($filters['occupation'])) { $where[] = 'c.occupation LIKE :occupation'; $params['occupation'] = '%' . $filters['occupation'] . '%'; }
        foreach (self::CITIZEN_FLAG_COLUMNS as $column) {
            if ($column === 'meritorious_person' && ($filters[$column] ?? null) !== null && $filters[$column] !== '') {
                $where[] = $this->meritoriousCitizenExpression('c', (int) $filters[$column] === 1);
            } elseif ($column === 'pupil' && ($filters[$column] ?? null) !== null && $filters[$column] !== '') {
                $where[] = ((int) $filters[$column] === 1 ? '' : 'NOT ') . StudentStatusService::studentSql('c');
            } elseif (($filters[$column] ?? null) !== null && $filters[$column] !== '' && $this->columnExists('citizens', $column)) {
                $where[] = 'c.' . $column . ' = :' . $column; $params[$column] = (int) $filters[$column];
            }
        }
        $areaCode = trim((string) ($filters['area_code'] ?? $filters['areaCode'] ?? $filters['area'] ?? ''));
        if ($areaCode !== '') { $where[] = 'h.area_code = :area_code'; $params['area_code'] = $areaCode; }
        $householdCode = trim((string) ($filters['householdCode'] ?? $filters['household_code'] ?? ''));
        if ($householdCode !== '') { $where[] = 'h.household_code LIKE :household_code'; $params['household_code'] = '%' . $householdCode . '%'; }
        $headName = trim((string) ($filters['headName'] ?? $filters['head_name'] ?? $filters['headCitizenName'] ?? ''));
        if ($headName !== '') { $where[] = $this->currentHeadNameExpression('h') . ' LIKE :head_name'; $params['head_name'] = '%' . $headName . '%'; }
        $citizenSearch = trim((string) ($filters['citizen'] ?? $filters['citizenSearch'] ?? $filters['citizen_search'] ?? ''));
        if ($citizenSearch !== '') {
            $parts = ['c.full_name LIKE :citizen_search'];
            if ($this->columnExists('citizens', 'citizen_code')) $parts[] = 'c.citizen_code LIKE :citizen_search';
            if ($this->columnExists('citizens', 'phone')) $parts[] = 'c.phone LIKE :citizen_search';
            $where[] = '(' . implode(' OR ', $parts) . ')'; $params['citizen_search'] = '%' . $citizenSearch . '%';
        }
        if (($filters['birth_year_from'] ?? '') !== '') { $where[] = 'YEAR(c.date_of_birth) >= :birth_year_from'; $params['birth_year_from'] = (int) $filters['birth_year_from']; }
        if (($filters['birth_year_to'] ?? '') !== '') { $where[] = 'YEAR(c.date_of_birth) <= :birth_year_to'; $params['birth_year_to'] = (int) $filters['birth_year_to']; }
        $gpsStatus = strtolower(trim((string) ($filters['gpsStatus'] ?? $filters['gps_status'] ?? '')));
        if ($gpsStatus !== '' && $this->columnExists('households', 'latitude') && $this->columnExists('households', 'longitude')) {
            if ($gpsStatus === 'located') $where[] = 'h.latitude IS NOT NULL AND h.longitude IS NOT NULL';
            if (in_array($gpsStatus, ['missing','unlocated'], true)) $where[] = '(h.latitude IS NULL OR h.longitude IS NULL)';
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function addCategoryWhere(array &$where, array &$params, string $category): void
    {
        $poor = '(h.poor_household = 1 OR ' . $this->activePovertyRecordExists('h', 'POOR') . ')';
        $nearPoor = '(h.near_poor_household = 1 OR ' . $this->activePovertyRecordExists('h', 'NEAR_POOR') . ')';
        $average = $this->activePovertyRecordExists('h', 'AVERAGE');
        $policy = '(' . $this->policySubjectHouseholdExists('h') . ' OR ' . $this->meritoriousHouseholdExists('h') . ' OR ' . $this->disabledHouseholdExists('h') . ')';
        match ($category) {
            'poor' => $where[] = $poor,
            'near_poor' => $where[] = $nearPoor,
            'average', 'medium' => $where[] = $average,
            'meritorious', 'policy' => $where[] = $policy,
            'normal' => $where[] = 'NOT ' . $poor . ' AND NOT ' . $nearPoor . ' AND NOT ' . $average . ' AND NOT ' . $policy,
            'other' => $where[] = $this->disabledHouseholdExists('h'),
            'escaped_poverty' => $this->addTextCategoryWhere($where, $params, $category),
            default => null,
        };
    }

    private function residenceStatusSql(string $householdAlias = 'h', string $countsAlias = 'v'): string
    {
        $citizenCondition = $this->activeCitizenCondition('rc');
        $total = "(SELECT COUNT(*) FROM citizens rc WHERE rc.household_id = $householdAlias.id AND $citizenCondition)";
        $atHome = "(SELECT COUNT(*) FROM citizens rc WHERE rc.household_id = $householdAlias.id AND $citizenCondition AND COALESCE(rc.presence_status,'AT_HOME') = 'AT_HOME')";
        $away = "(SELECT COUNT(*) FROM citizens rc WHERE rc.household_id = $householdAlias.id AND $citizenCondition AND rc.presence_status = 'AWAY')";
        return "CASE WHEN COALESCE($householdAlias.residence_status_mode,'AUTO') = 'AUTO' AND $total > 0 AND $atHome = 0 AND $away = $total THEN 'away_for_work' ELSE COALESCE($householdAlias.residence_status,'resident') END";
    }

    private function residenceStatus(mixed $value): ?string
    {
        $status = strtolower(trim((string) $value));
        if ($status === 'outside') return 'settled_elsewhere';
        return in_array($status, ['resident', 'away_for_work', 'settled_elsewhere', 'partial', 'inactive'], true) ? $status : null;
    }

    private function activeHouseholdCondition(string $alias): string
    {
        return $this->statistics()->householdCondition($alias);
    }

    private function currentHeadNameExpression(string $householdAlias): string
    {
        $condition = $this->activeCitizenCondition('report_head');
        return "(SELECT CASE WHEN COUNT(*) = 1 THEN MAX(NULLIF(TRIM(report_head.full_name), '')) ELSE NULL END FROM citizens report_head WHERE report_head.household_id=$householdAlias.id AND report_head.village_id=$householdAlias.village_id AND report_head.relationship='Chủ hộ' AND $condition)";
    }

    private function reportHeadName(mixed $value): string
    {
        $name = trim((string) $value);
        return $name !== '' ? $name : 'Chưa xác định chủ hộ';
    }

    private function activeCitizenCondition(string $alias): string
    {
        return $this->statistics()->citizenCondition($alias);
    }

    private function statistics(): PopulationStatistics
    {
        return $this->statistics ??= new PopulationStatistics();
    }
    private function addTextCategoryWhere(array &$where, array &$params, string $category): void
    {
        $label = ['escaped_poverty' => 'Hộ mới thoát nghèo', 'policy' => 'Hộ chính sách'][$category] ?? $category;
        $where[] = '(h.note LIKE :category_label OR h.note LIKE :category_key)';
        $params['category_label'] = '%' . $label . '%';
        $params['category_key'] = '%' . str_replace('_', ' ', $category) . '%';
    }

    private function categoryKey(mixed $value): string
    {
        $text = $this->normalize((string) $value);
        if ($text === '') return '';
        return match (true) {
            str_contains($text, 'can ngheo') || str_contains($text, 'near poor') => 'near_poor',
            str_contains($text, 'moi thoat ngheo') || str_contains($text, 'thoat ngheo') || str_contains($text, 'escaped poverty') => 'escaped_poverty',
            str_contains($text, 'trung binh') || str_contains($text, 'average') || str_contains($text, 'medium') => 'average',
            str_contains($text, 'chinh sach') || str_contains($text, 'policy') => 'policy',
            str_contains($text, 'co cong') || str_contains($text, 'gia dinh co cong') || str_contains($text, 'meritorious') => 'meritorious',
            str_contains($text, 'binh thuong') || str_contains($text, 'normal') || $text === 'khong' => 'normal',
            str_contains($text, 'khac') || str_contains($text, 'tan tat') || str_contains($text, 'khuyet tat') || str_contains($text, 'other') => 'other',
            str_contains($text, 'ngheo') || str_contains($text, 'poor') => 'poor',
            default => '',
        };
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) $value = $converted;
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $value));
    }

    private function laborGroup(array $row): string
    {
        $occupation = $this->normalize((string) ($row['occupation'] ?? ''));
        if ((int) ($row['not_attending_school'] ?? 0) === 1 || str_contains($occupation, 'chua di hoc')) return 'not_attending_school';
        if ((int) ($row['pupil'] ?? 0) === 1) return 'pupil';
        if ((int) ($row['student'] ?? 0) === 1 || str_contains($occupation, 'sinh vien')) return 'student';
        if ((int) ($row['retired'] ?? 0) === 1 || str_contains($occupation, 'nghi huu') || str_contains($occupation, 'huu tri')) return 'retired';
        if ((int) ($row['unemployed'] ?? 0) === 1 || str_contains($occupation, 'that nghiep') || str_contains($occupation, 'chua co viec') || str_contains($occupation, 'khong co viec')) return 'unemployed';
        if ((int) ($row['employed'] ?? 0) === 1) return 'employed';
        if ($occupation === '' || str_contains($occupation, 'khac') || str_contains($occupation, 'noi tro')) return 'other';
        return 'employed';
    }

    private function ensureReportTemplatesTable(): void
    {
        $this->assertReportTemplatesReady();
    }

    private function assertReportTemplatesReady(): void
    {
        $columns = ['id','user_id','name','type','filters_json','is_default','status','created_at','updated_at'];
        if (!$this->tableExists('report_templates')) {
            throw new \RuntimeException('Report templates schema is not provisioned: missing table report_templates');
        }
        foreach ($columns as $column) {
            if (!$this->columnExists('report_templates', $column)) {
                throw new \RuntimeException('Report templates schema is not provisioned: missing column report_templates.' . $column);
            }
        }
        foreach (['idx_report_templates_user', 'idx_report_templates_default'] as $index) {
            if (!$this->indexExists('report_templates', $index)) {
                throw new \RuntimeException('Report templates schema is not provisioned: missing index report_templates.' . $index);
            }
        }
    }

    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table', ['table' => $table]);
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index', ['table' => $table, 'index' => $index]);
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function flagSelects(string $alias): string
    {
        $parts = [];
        foreach (self::CITIZEN_FLAG_COLUMNS as $column) {
            if ($column === 'meritorious_person') {
                $parts[] = ', SUM(' . $this->meritoriousCitizenExpression($alias) . ") AS $column";
            } elseif ($column === 'pupil') {
                $parts[] = ', SUM(' . StudentStatusService::studentSql($alias) . ") AS $column";
            } else {
                $parts[] = ', ' . ($this->columnExists('citizens', $column) ? "SUM($alias.$column=1)" : '0') . " AS $column";
            }
        }
        return implode('', $parts);
    }

    private function meritoriousCitizenExpression(string $alias, bool $positive = true): string
    {
        $parts = [];
        foreach (self::MERITORIOUS_POLICY_COLUMNS as $column) {
            if ($this->columnExists('citizens', $column)) $parts[] = $alias . '.' . $column . '=1';
        }
        if (!$parts) return $positive ? '0=1' : '1=1';
        $expression = '(' . implode(' OR ', $parts) . ')';
        return $positive ? $expression : 'NOT ' . $expression;
    }

    private function meritoriousHouseholdExists(string $alias): string
    {
        $citizenPolicy = $this->meritoriousCitizenExpression('mhc');
        if ($citizenPolicy === '0=1') return '0=1';
        return 'EXISTS (SELECT 1 FROM citizens mhc WHERE mhc.household_id=' . $alias . '.id AND ' . $this->activeCitizenCondition('mhc') . ' AND ' . $citizenPolicy . ')';
    }

    private function disabledHouseholdExists(string $alias): string
    {
        if (!$this->columnExists('citizens', 'disabled_person')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizens dhc WHERE dhc.household_id=' . $alias . '.id AND ' . $this->activeCitizenCondition('dhc') . ' AND dhc.disabled_person=1)';
    }

    private function activePovertyTypeExpr(string $householdAlias): string
    {
        if (!$this->tableExists('household_poverty_records')) return 'NULL';
        return '(SELECT hpr.poverty_type FROM household_poverty_records hpr WHERE hpr.household_id=' . $householdAlias . '.id AND hpr.status="ACTIVE" AND hpr.deleted_at IS NULL AND ' . $this->tenantWhere('hpr', 'household_poverty_records') . ' ORDER BY hpr.effective_from DESC, hpr.id DESC LIMIT 1)';
    }
    private function activePovertyRecordExists(string $householdAlias, ?string $type = null): string
    {
        if (!$this->tableExists('household_poverty_records')) return '0=1';
        if ($type === 'AVERAGE') {
            $typeClause = ' AND hpr.poverty_type IN ("NONE","MEDIUM")';
        } else {
            $typeClause = $type !== null ? ' AND hpr.poverty_type="' . $type . '"' : '';
        }
        return 'EXISTS (SELECT 1 FROM household_poverty_records hpr WHERE hpr.household_id=' . $householdAlias . '.id AND hpr.status="ACTIVE" AND hpr.deleted_at IS NULL' . $typeClause . ' AND ' . $this->tenantWhere('hpr', 'household_poverty_records') . ' LIMIT 1)';
    }

    private function policySubjectHouseholdExists(string $householdAlias): string
    {
        if (!$this->tableExists('citizen_policy_records') || !$this->tableExists('policy_subject_types') || !$this->tableExists('citizens')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizen_policy_records cpr INNER JOIN policy_subject_types pst ON pst.id=cpr.policy_type_id INNER JOIN citizens pc ON pc.id=cpr.citizen_id WHERE pc.household_id=' . $householdAlias . '.id AND cpr.status IN ("ACTIVE","PAUSED") AND cpr.deleted_at IS NULL AND pst.deleted_at IS NULL AND COALESCE(pst.is_active,1)=1 AND ' . $this->activeCitizenCondition('pc') . ' AND ' . $this->tenantWhere('cpr', 'citizen_policy_records') . ' AND ' . $this->tenantWhere('pst', 'policy_subject_types') . ' AND ' . $this->tenantWhere('pc', 'citizens') . ' LIMIT 1)';
    }
    private function countPercent(array $row, string $key, int $total): string { $count = (int) ($row[$key] ?? 0); return $count . ' (' . $this->percent($count, $total) . ')'; }
    private function healthInsuranceCoveredText(array $stats): string { return $stats['insured'] . '/' . $stats['total'] . ' nhân khẩu'; }
    private function percentValue(float|int $value): string { return number_format((float) $value, 2, '.', '') . '%'; }
    private function percent(int $count, int $total): string { return number_format($total > 0 ? ($count * 100 / $total) : 0, 2, ',', '.') . '%'; }

    private function table(string $title, array $headers, array $rows, array $filters): array { return ['title' => $title, 'headers' => $headers, 'rows' => $rows, 'totalRows' => count($rows), 'filters' => $filters, 'generatedAt' => date('c')]; }
    private function householdCategories(array $row): string
    {
        $labels = [];
        $activePovertyType = strtoupper((string) ($row['active_poverty_type'] ?? ''));
        if ($activePovertyType === 'POOR' || (int) ($row['poor_household'] ?? 0) === 1) $labels[] = 'Hộ nghèo';
        if ($activePovertyType === 'NEAR_POOR' || (int) ($row['near_poor_household'] ?? 0) === 1) $labels[] = 'Hộ cận nghèo';
        if ($activePovertyType === 'NONE' || $activePovertyType === 'MEDIUM') $labels[] = 'Hộ trung bình';
        if ((int) ($row['policy_subject_household'] ?? 0) === 1 || (int) ($row['meritorious_policy'] ?? 0) === 1 || (int) ($row['disabled_policy'] ?? 0) === 1) $labels[] = 'Hộ chính sách';
        $noteKey = $this->categoryKey((string) ($row['note'] ?? ''));
        if ($noteKey === 'escaped_poverty') $labels[] = 'Hộ mới thoát nghèo';
        return $labels ? implode(', ', array_values(array_unique($labels))) : 'Hộ bình thường';
    }
    private function date(?string $value): string { if (!$value) return ''; [$y, $m, $d] = explode('-', substr($value, 0, 10)); return "$d/$m/$y"; }
    private function residency(?string $value): string { return $value === 'TEMPORARY' ? 'Tạm trú' : 'Thường trú'; }
    private function presence(?string $value): string { return $value === 'MOVED_OUT' ? 'Đã chuyển đi' : ($value === 'AWAY' ? 'Đi vắng' : 'Ở nhà'); }
    private function life(?string $value): string { return $value === 'DECEASED' ? 'Đã chết' : 'Còn sống'; }
    private function movement(?string $value): string { return ['BIRTH' => 'Sinh', 'DEATH' => 'Tử', 'MOVE_IN' => 'Chuyển đến', 'MOVE_OUT' => 'Chuyển đi', 'TEMPORARY_RESIDENCE' => 'Tạm trú', 'TEMPORARY_ABSENCE' => 'Tạm vắng', 'OTHER' => 'Khác'][$value] ?? (string) $value; }

    public function center(): array
    {
        return [
            'groups' => [
                ['key' => 'population', 'title' => 'Báo cáo dân cư', 'icon' => 'fa-users', 'description' => 'Nhân khẩu, gioi tinh, do tuoi, nghe nghiep, BHYT, Dang vien, Doan vien.', 'types' => ['population','health_insurance','health-insurance-missing','health-insurance-expiring','health-insurance-expired','health-insurance-household','health-insurance-area','children','elderly','labor','party_member','youth_union','gender','age']],
                ['key' => 'household', 'title' => 'Báo cáo hộ gia đình', 'icon' => 'fa-house-chimney', 'description' => 'Danh sách hộ, chu ho, khu vuc, ho ngheo va ho can ngheo.', 'types' => ['household','away-for-work-households','poor-households','near-poor-households','settled-elsewhere-households','special']],
                ['key' => 'contributions', 'title' => 'Báo cáo đóng góp hộ', 'icon' => 'fa-hand-holding-dollar', 'description' => 'Danh sach thu, ky nhan, mien giam, cong no va tong hop dong gop theo dot/nam.', 'types' => ['contributions-list','contributions-collection','contributions-unpaid-list','contributions-partial','contributions-exempt','contributions-summary','contributions-year-summary','contributions-by-contribution']],
                ['key' => 'household_business', 'title' => 'Báo cáo hộ sản xuất và kinh doanh', 'icon' => 'fa-store', 'description' => 'Danh sách hộ sản xuất, ho kinh doanh, nganh nghe, trang thai va khu vuc GIS.', 'types' => ['household-business-production','household-business-trade','household-business-sector','household-business-status','household-business-gis','household-business-ocop','household-business-food-safety','household-business-social-insurance','household-business-economic-type','household-business-scale','household-business-product']],
                ['key' => 'agricultural_land', 'title' => 'Báo cáo quỹ đất nông nghiệp', 'icon' => 'fa-map', 'description' => 'Tong hop dien tich dat nong nghiep theo tung khu doc lap voi ho dan va san xuat.', 'types' => ['agricultural-land','agricultural-land-village','agricultural-land-zone','agricultural-land-year','agricultural-land-year-compare']],
                ['key' => 'agriculture', 'title' => 'Báo cáo sản xuất nông nghiệp', 'icon' => 'fa-seedling', 'description' => 'Danh sach thua dat, chu the san xuat, dien tich, cay trong, mua vu, san luong va thiet hai.', 'types' => ['agriculture','agriculture-producers','agriculture-area','agriculture-crop','agriculture-season','agriculture-production','agriculture-revenue','agriculture-damage']],
                ['key' => 'livestock', 'title' => 'Báo cáo vật nuôi', 'icon' => 'fa-paw', 'description' => 'Danh sách vật nuôi, thong ke theo loai, tiem phong va dich benh.', 'types' => ['livestock','livestock-by-type','livestock-vaccinated','livestock-unvaccinated','livestock-disease','livestock-pig-farms','livestock-pig-sow','livestock-pig-meat','livestock-pig-sow-and-meat']],
                ['key' => 'rural_clean_water', 'title' => 'Báo cáo nước sạch nông thôn', 'icon' => 'fa-faucet-drip', 'description' => 'Tổng hợp, danh sách chi tiết và chỉ tiêu Nông thôn mới về nước sạch nông thôn.', 'types' => ['rural-clean-water','rural-clean-water-detail','rural-clean-water-standard','rural-clean-water-hygienic','rural-clean-water-centralized','rural-clean-water-household-scale','rural-clean-water-non-compliant','rural-clean-water-unknown']],                ['key' => 'defense_security', 'title' => 'Bao cao Quoc phong - An ninh', 'icon' => 'fa-shield-halved', 'description' => 'Nghia vu quan su, dan quan tu ve va luc luong bao ve ANTT co so.', 'types' => ['defense-security','defense-security-nvqs','defense-security-upcoming-registration','defense-security-registration-age','defense-security-unregistered','defense-security-preliminary','defense-security-medical','defense-security-eligible','defense-security-deferred','defense-security-exempt','defense-security-selected','defense-security-enlisted','defense-security-active-service','defense-security-discharged','defense-security-militia','defense-security-antt']],

                ['key' => 'party_members', 'title' => 'Báo cáo Đảng viên', 'icon' => 'fa-flag', 'description' => 'Danh sách Đảng viên theo chi bo, do tuoi, gioi tinh, chuc vu, loai va tinh trang sinh hoat.', 'types' => ['party-members','party-members-branch','party-members-age','party-members-gender','party-members-position','party-members-official','party-members-probationary','party-members-status']],
                ['key' => 'vehicles', 'title' => 'Báo cáo xe cộ', 'icon' => 'fa-car', 'description' => 'Danh sách phương tiện, phan loai, bien so, dang kiem va bao hiem.', 'types' => ['vehicles','vehicles-by-type','vehicles-missing-plate','vehicles-expired-inspection','vehicles-expired-insurance']],
                ['key' => 'houses', 'title' => 'Báo cáo nhà ở và công trình', 'icon' => 'fa-building-user', 'description' => 'Danh sach nha o, nha xuong cap, PCCC, GPS va cong trinh phu.', 'types' => ['houses','houses-degraded','houses-temporary','houses-fire-risk','houses-missing-gps','houses-business','house-structures']],
                ['key' => 'public_assets', 'title' => 'Báo cáo công trình công cộng', 'icon' => 'fa-building-columns', 'description' => 'Danh sách công trình công cộng, GPS, khu vuc, don vi quan ly va kiem ke tai san.', 'types' => ['public-assets','public-assets-located','public-assets-missing-gps','public-assets-inventory']],
                ['key' => 'movement', 'title' => 'Báo cáo biến động', 'icon' => 'fa-right-left', 'description' => 'Khai sinh, khai tu, chuyen di, chuyen den, tam tru, tam vang.', 'types' => ['migration','temporary_residence','temporary_absence','births','deaths']],
                ['key' => 'gis', 'title' => 'Báo cáo GIS', 'icon' => 'fa-map-location-dot', 'description' => 'Ho da dinh vi, chua dinh vi, ty le hoan thanh GPS theo khu vuc va thoi gian.', 'types' => ['gis','gis-located','gis-unlocated']],
                ['key' => 'digital_profile', 'title' => 'Báo cáo Hồ sơ số', 'icon' => 'fa-folder-open', 'description' => 'Ho so hoan chinh, thieu anh, thieu giay to va chua hoan thien.', 'types' => ['digital-profile','profile-complete','profile-missing-photo','profile-missing-documents','profile-incomplete']],
                ['key' => 'operation', 'title' => 'Báo cáo điều hành', 'icon' => 'fa-tower-broadcast', 'description' => 'Chi tieu nhanh phuc vu dieu hanh va theo doi tien do.', 'types' => ['summary']],
                ['key' => 'summary', 'title' => 'Báo cáo tổng hợp', 'icon' => 'fa-chart-pie', 'description' => 'Tong hop toan he thong theo nhieu dieu kien loc.', 'types' => ['summary']],
            ],
            'templates' => [
                ['key' => 'household-form', 'title' => 'Phieu quan ly ho gia dinh', 'type' => 'household'],
                ['key' => 'household-list', 'title' => 'Danh sach ho', 'type' => 'household'],
                ['key' => 'settled-elsewhere-households', 'title' => 'Báo cáo hộ dân sinh sống ổn định ở nơi khác', 'type' => 'settled-elsewhere-households'],
                ['key' => 'away-for-work-households', 'title' => 'Báo cáo Hộ đi làm ăn xa', 'type' => 'away-for-work-households'],
                ['key' => 'citizen-list', 'title' => 'Danh sach nhan khau', 'type' => 'population'],
                ['key' => 'children-list', 'title' => 'Danh sach tre em', 'type' => 'children'],
                ['key' => 'elderly-list', 'title' => 'Danh sach nguoi cao tuoi', 'type' => 'elderly'],
                ['key' => 'labor-list', 'title' => 'Danh sach lao dong', 'type' => 'labor'],
                ['key' => 'health-insurance-summary', 'title' => 'Thống kê Bảo hiểm y tế', 'type' => 'health_insurance'],
                ['key' => 'party-list', 'title' => 'Danh sach Dang vien', 'type' => 'party_member'],
                ['key' => 'poor-list', 'title' => 'Danh sach ho ngheo', 'type' => 'poor-households'],
                ['key' => 'near-poor-list', 'title' => 'Danh sach ho can ngheo', 'type' => 'near-poor-households'],
                ['key' => 'contribution-household-list', 'title' => 'Danh sach ho dong gop', 'type' => 'contributions-list'],
                ['key' => 'contribution-collection-list', 'title' => 'Danh sach thu theo tung dot', 'type' => 'contributions-collection'],
                ['key' => 'contribution-signature-list', 'title' => 'Danh sach ky nhan dong gop', 'type' => 'contributions-signature'],
                ['key' => 'contribution-unpaid-list', 'title' => 'Danh sach ho chua hoan thanh nghia vu', 'type' => 'contributions-unpaid-list'],
                ['key' => 'contribution-exempt-list', 'title' => 'Danh sach ho duoc mien', 'type' => 'contributions-exempt'],
                ['key' => 'contribution-summary-campaign', 'title' => 'Bao cao tong hop cuoi dot', 'type' => 'contributions-summary'],
                ['key' => 'contribution-summary-year', 'title' => 'Bao cao tong hop theo nam', 'type' => 'contributions-year-summary'],
                ['key' => 'household-business-production', 'title' => 'Danh sach ho san xuat', 'type' => 'household-business-production'],
                ['key' => 'household-business-trade', 'title' => 'Danh sach ho kinh doanh', 'type' => 'household-business-trade'],
                ['key' => 'agricultural-land-list', 'title' => 'Danh sach khu dat nong nghiep', 'type' => 'agricultural-land'],
                ['key' => 'agricultural-land-village', 'title' => 'Bao cao quy dat toan thon', 'type' => 'agricultural-land-village'],
                ['key' => 'agricultural-land-zone', 'title' => 'Bao cao quy dat theo khu', 'type' => 'agricultural-land-zone'],
                ['key' => 'agricultural-land-year', 'title' => 'Bao cao quy dat theo nam', 'type' => 'agricultural-land-year'],
                ['key' => 'agricultural-land-year-compare', 'title' => 'So sanh quy dat giua cac nam', 'type' => 'agricultural-land-year-compare'],
                ['key' => 'agriculture-list', 'title' => 'Danh sach thua san xuat nong nghiep', 'type' => 'agriculture'],
                ['key' => 'agriculture-damage', 'title' => 'Bao cao thiet hai san xuat nong nghiep', 'type' => 'agriculture-damage'],
                ['key' => 'livestock-list', 'title' => 'Danh sach vat nuoi', 'type' => 'livestock'],
                ['key' => 'party-members-list', 'title' => 'Danh sach Dang vien', 'type' => 'party-members'],
                ['key' => 'livestock-disease', 'title' => 'Danh sach ho co dich benh vat nuoi', 'type' => 'livestock-disease'],
                ['key' => 'vehicles-list', 'title' => 'Danh sach phuong tien', 'type' => 'vehicles'],
                ['key' => 'vehicles-expired-inspection', 'title' => 'Phuong tien het han kiem dinh', 'type' => 'vehicles-expired-inspection'],
                ['key' => 'public-assets-list', 'title' => 'Danh sach cong trinh cong cong', 'type' => 'public-assets'],
                ['key' => 'public-assets-missing-gps', 'title' => 'Cong trinh chua co GPS', 'type' => 'public-assets-missing-gps'],
                ['key' => 'public-assets-inventory', 'title' => 'Kiem ke tai san cong trinh', 'type' => 'public-assets-inventory'],
                ['key' => 'temporary-residence-list', 'title' => 'Danh sach tam tru', 'type' => 'temporary_residence'],
                ['key' => 'temporary-absence-list', 'title' => 'Danh sach tam vang', 'type' => 'temporary_absence'],
            ],
            'filters' => ['dateFrom','dateTo','area','householdCode','headName','householdId','citizen','gender','ageFrom','ageTo','occupation','health_insurance','has_health_insurance','party_member','youth_union_member','category','residencyStatus','presenceStatus','gpsStatus','digitalProfileStatus'],
            'exports' => ['preview','print','pdf','excel','word'],
            'scheduler' => ['ready' => true, 'enabled' => false, 'message' => 'Da chuan bi cau truc lap lich, chua bat gui tu dong.'],
        ];
    }

    public function biDashboard(array $filters = []): array
    {
        $dashboard = new \App\Models\Dashboard();
        $operation = new \App\Models\OperationCenter();
        $summary = $dashboard->summary($filters);
        $progress = $operation->progress($filters)['data']['items'] ?? [];
        return [
            'metrics' => $summary['metrics'] ?? [],
            'charts' => [
                'population' => $summary['charts']['population'] ?? [],
                'age' => $summary['charts']['ages'] ?? [],
                'gender' => $summary['charts']['population'] ?? [],
                'occupation' => $summary['charts']['occupations'] ?? [],
                'partyMembers' => $summary['charts']['partyMembers'] ?? [],
                'labor' => $summary['charts']['labor'] ?? [],
                'poverty' => $summary['charts']['poverty'] ?? [],
                'gpsProgress' => $summary['charts']['gpsProgress'] ?? [],
                'profileProgress' => $summary['charts']['profileProgress'] ?? [],
                'healthInsurance' => $summary['charts']['healthInsurance'] ?? [],
                'monthlyMovements' => $summary['charts']['monthlyChanges'] ?? [],
            ],
            'progress' => $progress,
            'filters' => $filters,
            'generatedAt' => date('c'),
        ];
    }

    public function gisReport(array $filters = [], string $mode = 'all'): array
    {
        $filters['gpsStatus'] = $mode === 'located' ? 'located' : ($mode === 'unlocated' ? 'missing' : ($filters['gpsStatus'] ?? null));
        [$where, $params] = $this->householdWhere($filters);
        $lat = $this->columnExists('households', 'latitude') ? 'h.latitude' : 'NULL';
        $lng = $this->columnExists('households', 'longitude') ? 'h.longitude' : 'NULL';
        $rows = $this->fetchAll("SELECT h.household_code, h.head_citizen_name, h.address, h.area_code, $lat AS latitude, $lng AS longitude, h.location_updated_at FROM households h $where ORDER BY h.area_code, h.household_code", $params);
        $body = array_map(fn($r) => [$r['household_code'], $r['head_citizen_name'], $r['address'], $r['area_code'], $r['latitude'], $r['longitude'], $this->date($r['location_updated_at'] ?? '')], $rows);
        $title = $mode === 'located' ? 'Bao cao ho da dinh vi GPS' : ($mode === 'unlocated' ? 'Bao cao ho chua dinh vi GPS' : 'Bao cao GIS ho gia dinh');
        return $this->table($title, ['Ma ho','Chu ho','Dia chi','Khu vuc','Vi do','Kinh do','Ngay cap nhat GPS'], $body, $filters);
    }

    public function digitalProfileReport(array $filters = [], string $mode = 'all'): array
    {
        $filters['digitalProfileStatus'] = $mode === 'complete' ? 'complete' : ($mode === 'incomplete' ? 'incomplete' : ($filters['digitalProfileStatus'] ?? null));
        [$where, $params] = $this->householdWhere($filters);
        $hasFiles = $this->tableExists('file_attachments');
        $fileModuleWhere = 'f.module=\'household\'';
        if ($hasFiles && $this->columnExists('file_attachments', 'entity_type')) $fileModuleWhere = '(' . $fileModuleWhere . ' OR f.entity_type=\'household\')';
        $fileStatusWhere = $hasFiles && $this->columnExists('file_attachments', 'status') ? ' AND f.status=\'ACTIVE\'' : '';
        $photoParts = [];
        if ($hasFiles && $this->columnExists('file_attachments', 'file_type')) $photoParts[] = "f.file_type IN ('PHOTO','image','image/jpeg','image/png')";
        if ($hasFiles && $this->columnExists('file_attachments', 'mime_type')) $photoParts[] = "f.mime_type LIKE 'image/%'";
        if ($hasFiles && $this->columnExists('file_attachments', 'profile_section')) $photoParts[] = "f.profile_section LIKE '%photo%'";
        $photoWhere = $photoParts ? ' AND (' . implode(' OR ', $photoParts) . ')' : '';
        $photoSql = $hasFiles ? "(SELECT COUNT(*) FROM file_attachments f WHERE f.entity_id=h.id AND $fileModuleWhere$fileStatusWhere$photoWhere)" : '0';
        $docSql = $hasFiles ? "(SELECT COUNT(*) FROM file_attachments f WHERE f.entity_id=h.id AND $fileModuleWhere$fileStatusWhere)" : '0';
        $rows = $this->fetchAll("SELECT h.household_code, h.head_citizen_name, h.address, h.area_code, $photoSql AS photo_count, $docSql AS document_count FROM households h $where ORDER BY h.household_code", $params);
        if ($mode === 'complete') $rows = array_values(array_filter($rows, fn($r) => (int) ($r['photo_count'] ?? 0) > 0 && (int) ($r['document_count'] ?? 0) > 0));
        if ($mode === 'incomplete') $rows = array_values(array_filter($rows, fn($r) => (int) ($r['photo_count'] ?? 0) === 0 || (int) ($r['document_count'] ?? 0) === 0));
        if ($mode === 'missing_photo') $rows = array_values(array_filter($rows, fn($r) => (int) ($r['photo_count'] ?? 0) === 0));
        if ($mode === 'missing_documents') $rows = array_values(array_filter($rows, fn($r) => (int) ($r['document_count'] ?? 0) === 0));
        $title = ['complete' => 'Bao cao ho so so hoan chinh', 'missing_photo' => 'Bao cao ho so thieu anh', 'missing_documents' => 'Bao cao ho so thieu giay to', 'incomplete' => 'Bao cao ho so chua hoan thien'][$mode] ?? 'Bao cao Ho so so';
        return $this->table($title, ['Ma ho','Chu ho','Dia chi','Khu vuc','So anh','So giay to','Trang thai'], array_map(fn($r) => [$r['household_code'], $r['head_citizen_name'], $r['address'], $r['area_code'], (int) $r['photo_count'], (int) $r['document_count'], ((int) $r['photo_count'] > 0 && (int) $r['document_count'] > 0) ? 'Hoan chinh' : 'Chua hoan thien'], $rows), $filters);
    }

    public function templates(int $userId): array
    {
        $this->ensureReportTemplatesTable();
        return $this->fetchAll('SELECT id, name, type, filters_json, is_default, created_at, updated_at FROM report_templates WHERE user_id=:user_id AND status="ACTIVE" ORDER BY is_default DESC, updated_at DESC, id DESC', ['user_id' => $userId]);
    }

    public function saveTemplate(int $userId, array $input): array
    {
        $this->ensureReportTemplatesTable();
        $name = trim((string) ($input['name'] ?? '')) ?: 'Mau bao cao';
        $type = trim((string) ($input['type'] ?? 'summary')) ?: 'summary';
        $filters = is_array($input['filters'] ?? null) ? $input['filters'] : [];
        $isDefault = !empty($input['isDefault']) ? 1 : 0;
        if ($isDefault) $this->execute('UPDATE report_templates SET is_default=0 WHERE user_id=:user_id', ['user_id' => $userId]);
        $id = $this->insert('INSERT INTO report_templates (user_id, name, type, filters_json, is_default, status, created_at, updated_at) VALUES (:user_id,:name,:type,:filters,:is_default,"ACTIVE",NOW(),NOW())', ['user_id' => $userId, 'name' => $name, 'type' => $type, 'filters' => json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'is_default' => $isDefault]);
        return $this->fetchOne('SELECT id, name, type, filters_json, is_default, created_at, updated_at FROM report_templates WHERE id=:id', ['id' => $id]) ?: ['id' => $id, 'name' => $name, 'type' => $type, 'filters_json' => json_encode($filters), 'is_default' => $isDefault];
    }

    public function deleteTemplate(int $userId, int $id): void
    {
        $this->ensureReportTemplatesTable();
        $this->execute('UPDATE report_templates SET status="DELETED", updated_at=NOW() WHERE id=:id AND user_id=:user_id', ['id' => $id, 'user_id' => $userId]);
    }

    public function setDefaultTemplate(int $userId, int $id): void
    {
        $this->ensureReportTemplatesTable();
        $this->execute('UPDATE report_templates SET is_default=0 WHERE user_id=:user_id', ['user_id' => $userId]);
        $this->execute('UPDATE report_templates SET is_default=1, updated_at=NOW() WHERE id=:id AND user_id=:user_id AND status="ACTIVE"', ['id' => $id, 'user_id' => $userId]);
    }

}
