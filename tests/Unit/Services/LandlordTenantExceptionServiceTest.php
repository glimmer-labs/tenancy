<?php

use Glimmer\Tenancy\Exceptions\TenantIsForbidden;
use Glimmer\Tenancy\Services\LandlordTenantExceptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

it('redirects forbidden landlord tenant exception requests', function () {
    $redirect = (new LandlordTenantExceptionService)->redirect('/dashboard');

    $response = $redirect(TenantIsForbidden::make(), Request::create('/'));

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toBe(url('/dashboard'))
        ->and(session()->has('errors'))->toBeTrue();
});
