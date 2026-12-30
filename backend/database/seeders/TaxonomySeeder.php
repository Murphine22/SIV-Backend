<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TaxonomySeeder extends Seeder
{
	public function run(): void
	{
		$now = now();
		$values = [
			'interest' => ['agriculture' => 'Agriculture', 'livestock_fisheries' => 'Livestock and fisheries', 'artisanship_construction' => 'Artisanship and construction', 'commerce' => 'Commerce', 'technology' => 'Technology', 'education_research' => 'Education and research', 'hospitality' => 'Hospitality', 'logistics' => 'Logistics', 'entrepreneurship' => 'Entrepreneurship', 'professional_services' => 'Professional services', 'employment' => 'Employment'],
			'skill' => ['farming' => 'Farming', 'livestock' => 'Livestock', 'fishing' => 'Fishing', 'carpentry' => 'Carpentry', 'masonry' => 'Masonry', 'tailoring' => 'Tailoring', 'welding' => 'Welding', 'programming' => 'Programming', 'teaching' => 'Teaching', 'driving' => 'Driving', 'hospitality' => 'Hospitality'],
		];
		foreach ($values as $type => $entries) {
			foreach ($entries as $code => $label) {
				DB::table('taxonomies')->updateOrInsert(['type' => $type, 'code' => $code], ['label' => $label, 'is_active' => true, 'updated_at' => $now, 'created_at' => $now]);
			}
		}
	}
}
