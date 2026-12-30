<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AdminCrudController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClusterController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\GeographyController;
use App\Http\Controllers\Api\V1\HousingAdminController;
use App\Http\Controllers\Api\V1\HousingEoiController;
use App\Http\Controllers\Api\V1\IdentityReviewController;
use App\Http\Controllers\Api\V1\InvestorAdminController;
use App\Http\Controllers\Api\V1\LocationAdminController;
use App\Http\Controllers\Api\V1\LocationProposalController;
use App\Http\Controllers\Api\V1\InvestorController;
use App\Http\Controllers\Api\V1\ParticipantController;
use App\Http\Controllers\Api\V1\ParticipantRegistrationController;
use App\Http\Controllers\Api\V1\SivIdController;
use App\Http\Controllers\Api\V1\TaxonomyController;
use Illuminate\Support\Facades\Route;

Route::get('/openapi.yaml', function () {
	abort_unless(is_file(base_path('openapi.yaml')), 404);

	return response(file_get_contents(base_path('openapi.yaml')), 200, [
		'Content-Type' => 'application/vnd.oai.openapi;version=3.0.3',
		'Cache-Control' => 'public, max-age=300',
	]);
})->middleware('throttle:30,1');

Route::prefix('v1')->group(function (): void {
	Route::get('/health', fn (\Illuminate\Http\Request $request) => \App\Support\ApiResponse::success($request, ['status' => 'ok'], 'API is healthy.'));
	Route::get('/ready', function (\Illuminate\Http\Request $request) {
		try {
			\Illuminate\Support\Facades\DB::connection()->select('select 1');
			\Illuminate\Support\Facades\Redis::connection()->ping();
			return \App\Support\ApiResponse::success($request, ['database' => 'ok', 'redis' => 'ok'], 'API is ready.');
		} catch (\Throwable $exception) {
			report($exception);
			return response()->json(['success' => false, 'message' => 'A required dependency is unavailable.', 'errors' => (object) [], 'meta' => ['request_id' => $request->attributes->get('request_id')]], 503);
		}
	});

	Route::get('/geography', [GeographyController::class, 'index'])->middleware('throttle:120,1');
	Route::post('/geography/proposals', [LocationProposalController::class, 'store'])->middleware('throttle:10,1');
	Route::get('/taxonomies', [TaxonomyController::class, 'index'])->middleware('throttle:120,1');
	Route::get('/siv-ids/{sivId}', [SivIdController::class, 'show'])->middleware('throttle:60,1');
	Route::post('/registrations', [ParticipantRegistrationController::class, 'store'])->middleware('throttle:10,1');
	Route::post('/registrations/{registration}/resend-otp', [ParticipantRegistrationController::class, 'resendOtp'])->whereUuid('registration')->middleware('throttle:3,10');
	Route::post('/registrations/{registration}/verify-phone', [ParticipantRegistrationController::class, 'verifyPhone'])->whereUuid('registration')->middleware('throttle:10,1');
	Route::post('/investors', [InvestorController::class, 'store'])->middleware('throttle:10,1');
	Route::post('/housing-eois', [HousingEoiController::class, 'store'])->middleware('throttle:10,1');

	Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
	Route::post('/auth/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1');
	Route::post('/auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
	Route::middleware('auth:sanctum')->group(function (): void {
		Route::post('/auth/logout', [AuthController::class, 'logout']);
		Route::get('/auth/me', [AuthController::class, 'me']);
		Route::middleware('role:admin,state_coordinator,lga_coordinator,analyst')->group(function (): void {
			Route::get('/participants', [ParticipantController::class, 'index']);
			Route::get('/participants/{participant}', [ParticipantController::class, 'show']);
			Route::get('/housing-eois', [HousingAdminController::class, 'index']);
		});
		Route::get('/clusters/{cluster}/memberships', [ClusterController::class, 'memberships'])->middleware('role:admin,state_coordinator,lga_coordinator,cluster_manager');
		Route::middleware('role:admin,state_coordinator,lga_coordinator')->group(function (): void {
			Route::get('/participants/{participant}/identity', [IdentityReviewController::class, 'show']);
			Route::patch('/participants/{participant}/review', [AdminController::class, 'reviewParticipant']);
			Route::patch('/participants/{participant}', [AdminCrudController::class, 'updateParticipant']);
			Route::delete('/participants/{participant}', [AdminCrudController::class, 'deleteParticipant']);
		});
		Route::middleware('role:admin')->group(function (): void {
			Route::get('/geography/{location}', [AdminCrudController::class, 'showLocation'])->whereNumber('location');
			Route::patch('/geography/{location}', [AdminCrudController::class, 'updateLocation'])->whereNumber('location');
			Route::delete('/geography/{location}', [AdminCrudController::class, 'deleteLocation'])->whereNumber('location');
			Route::post('/admin/taxonomies', [AdminCrudController::class, 'storeTaxonomy']);
			Route::patch('/admin/taxonomies/{taxonomy}', [AdminCrudController::class, 'updateTaxonomy'])->whereNumber('taxonomy');
			Route::delete('/admin/taxonomies/{taxonomy}', [AdminCrudController::class, 'deleteTaxonomy'])->whereNumber('taxonomy');
			Route::get('/geography/proposals', [LocationProposalController::class, 'index']);
			Route::get('/geography/proposals/{proposal}/contact', [LocationProposalController::class, 'show']);
			Route::post('/geography/proposals/{proposal}/review', [LocationProposalController::class, 'review']);
			Route::get('/users', [AdminController::class, 'users']);
			Route::post('/users', [AdminController::class, 'createUser']);
			Route::get('/users/{user}', [AdminCrudController::class, 'showUser'])->whereNumber('user');
			Route::patch('/users/{user}', [AdminCrudController::class, 'updateUser'])->whereNumber('user');
			Route::delete('/users/{user}', [AdminCrudController::class, 'deleteUser'])->whereNumber('user');
			Route::post('/geography', [LocationAdminController::class, 'store']);
			Route::get('/audit-events', [AdminController::class, 'auditEvents']);
			Route::get('/investors', [InvestorAdminController::class, 'index']);
			Route::get('/investors/{investor}/contact', [InvestorAdminController::class, 'showContact']);
			Route::get('/investors/{investor}', [AdminCrudController::class, 'showInvestor']);
			Route::patch('/investors/{investor}/status', [InvestorAdminController::class, 'updateStatus']);
			Route::delete('/investors/{investor}', [AdminCrudController::class, 'deleteInvestor']);
			Route::patch('/housing-eois/{eoi}/status', [HousingAdminController::class, 'updateStatus']);
			Route::get('/housing-eois/{eoi}', [AdminCrudController::class, 'showHousingEoi']);
			Route::delete('/housing-eois/{eoi}', [AdminCrudController::class, 'deleteHousingEoi']);
			Route::post('/clusters', [ClusterController::class, 'store']);
			Route::patch('/clusters/{cluster}', [AdminCrudController::class, 'updateCluster']);
			Route::delete('/clusters/{cluster}', [AdminCrudController::class, 'deleteCluster']);
		});
		Route::get('/clusters', [ClusterController::class, 'index']);
		Route::get('/clusters/{cluster}/needs-resources', [ClusterController::class, 'resources']);
		Route::post('/clusters/{cluster}/needs-resources', [ClusterController::class, 'storeResource']);
		Route::patch('/clusters/{cluster}/needs-resources/{resource}', [ClusterController::class, 'updateResource'])->whereNumber('resource');
		Route::delete('/clusters/{cluster}/needs-resources/{resource}', [ClusterController::class, 'deleteResource'])->whereNumber('resource');
		Route::post('/clusters/{cluster}/join', [ClusterController::class, 'join']);
		Route::delete('/clusters/{cluster}/membership', [ClusterController::class, 'leave']);
		Route::patch('/clusters/{cluster}/memberships/{membership}', [ClusterController::class, 'review']);
		Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('role:admin,state_coordinator,lga_coordinator,analyst');
	});
});
