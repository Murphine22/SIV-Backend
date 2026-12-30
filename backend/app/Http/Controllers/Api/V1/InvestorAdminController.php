<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\ProtectedValue;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvestorAdminController
{
	public function index(Request $request)
	{
		$data = $request->validate(['status' => ['nullable', 'in:new,contacted,qualified,closed'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
		$items = DB::table('investors')->select(['id', 'investor_type', 'sectors', 'preferred_location_ids', 'capacity_band', 'investment_type', 'location_preference', 'status', 'created_at'])
			->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))
			->orderByDesc('created_at')->paginate($data['per_page'] ?? 25);
		return ApiResponse::success($request, $items->items(), 'Investor expressions of interest.')
			->withHeaders(['X-Total-Count' => (string) $items->total(), 'X-Current-Page' => (string) $items->currentPage()]);
	}

	public function showContact(Request $request, string $investor, ProtectedValue $protectedValue)
	{
		$request->validate(['reason' => ['required', 'string', 'min:8', 'max:500']]);
		$item = DB::table('investors')->where('id', $investor)->first();
		abort_unless($item, 404, 'Investor expression of interest not found.');
		DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'investor.contact_read', 'subject_type' => 'investor', 'subject_id' => $investor, 'metadata' => json_encode(['reason' => $request->input('reason')]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		return ApiResponse::success($request, [
			'organization_name' => $item->organization_name === null ? null : $protectedValue->decrypt($item->organization_name),
			'contact_name' => $protectedValue->decrypt($item->contact_name),
			'email' => $item->email_encrypted === null ? null : $protectedValue->decrypt($item->email_encrypted),
			'phone' => $protectedValue->decrypt($item->phone_encrypted),
		], 'Restricted investor contact details.');
	}

	public function updateStatus(Request $request, string $investor)
	{
		$data = $request->validate(['status' => ['required', 'in:contacted,qualified,closed'], 'follow_up_note' => ['nullable', 'string', 'max:1000']]);
		DB::transaction(function () use ($request, $investor, $data) {
			$updated = DB::table('investors')->where('id', $investor)->whereIn('status', ['new', 'contacted', 'qualified'])->update(['status' => $data['status'], 'updated_at' => now()]);
			abort_unless($updated, 404, 'Investor EOI not found or already closed.');
			DB::table('audit_events')->insert(['actor_user_id' => $request->user()->id, 'event_type' => 'investor.status_changed', 'subject_type' => 'investor', 'subject_id' => $investor, 'metadata' => json_encode(['status' => $data['status'], 'follow_up_note' => $data['follow_up_note'] ?? null]), 'request_id' => $request->attributes->get('request_id'), 'created_at' => now()]);
		});
		return ApiResponse::success($request, ['id' => $investor, 'status' => $data['status']], 'Investor follow-up status updated.');
	}
}
