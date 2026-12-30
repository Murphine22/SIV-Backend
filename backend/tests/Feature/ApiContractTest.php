<?php

test('OpenAPI contract is available for direct Postman import', function () {
	$this->get('/api/openapi.yaml')
		->assertOk()
		->assertHeader('Content-Type', 'application/vnd.oai.openapi;version=3.0.3')
		->assertSee('openapi: 3.0.3', false)
		->assertSee('/registrations/{registration}/verify-phone', false);
});

test('health endpoint uses the common success envelope', function () {
	$this->getJson('/api/v1/health')
		->assertOk()
		->assertJsonPath('success', true)
		->assertJsonPath('data.status', 'ok');
});

test('registration validates input and uses the common error envelope', function () {
	$this->postJson('/api/v1/registrations', [])
		->assertUnprocessable()
		->assertJsonPath('success', false)
		->assertJsonPath('message', 'Validation failed.')
		->assertJsonStructure(['errors' => ['full_name', 'phone', 'identification.type', 'identification.number', 'consent.version']]);
});

test('participant and restricted contact APIs require authentication', function () {
	$this->getJson('/api/v1/participants')->assertUnauthorized();
	$this->getJson('/api/v1/participants/00000000-0000-4000-8000-000000000001/identity?reason=case%20review')->assertUnauthorized();
	$this->getJson('/api/v1/investors/00000000-0000-4000-8000-000000000001/contact?reason=case%20review')->assertUnauthorized();
	$this->getJson('/api/v1/users')->assertUnauthorized();
});
