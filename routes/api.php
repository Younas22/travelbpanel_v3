<?php

use App\Http\Controllers\API\AmadeusEnterpriseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\FlightsController;
use App\Http\Controllers\API\Hotels\HotelbedsController;
use App\Http\Controllers\API\Hotels\AgodaController;
use App\Http\Controllers\API\Hotels\WebbedsController;
use App\Http\Controllers\API\Flights\SabreController;
use App\Http\Controllers\API\Flights\AmadeusQuickConnectController;
use App\Http\Controllers\API\Flights\DuffelController;


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::controller(FlightsController::class)->group(function(){
    Route::get('flights_airports', 'flights_airports');
    // Umrah route with return date
    Route::get('umrah/{origin}/{destination}/{departureDate}/{returnDate}/{adult}/{child}/{infant}', 'umrahSearch');
    // Umrah route without return date
    Route::get('umrah/{origin}/{destination}/{departureDate}/{adult}/{child}/{infant}', 'umrahSearch');
});

Route::get('/hotel_destinations', [FlightsController::class, 'hotelDestinations']);
Route::get('/umrah-locations', [FlightsController::class, 'umrahLocations']);
Route::get('/countries', [FlightsController::class, 'countries']);
Route::get('/tour-package-types', [FlightsController::class, 'tourPackageTypes']);

/*
|--------------------------------------------------------------------------
| AmadeusEnterprise API ROUTES
|--------------------------------------------------------------------------
| These routes handle integration with the Amadeus Enterprise API.
|
*/

Route::controller(AmadeusEnterpriseController::class)->group(function(){
    Route::post('amadeus_enterprise/flight_search', 'flight_search');
});
Route::controller(AmadeusEnterpriseController::class)->group(function(){
    Route::post('amadeus_enterprise/booking', 'booking');
});
//Route::controller(AmadeusEnterpriseController::class)->group(function(){
//    Route::post('amadeus_enterprise/get_fare_calendar', 'get_fare_calendar');
//});

/*
|--------------------------------------------------------------------------
| Sabre API ROUTES
|--------------------------------------------------------------------------
|
| These routes handle integration with the Sabre API.
| Each route corresponds to a specific endpoint used to
| search and retrieve hotel data from Sabre.
|
*/
Route::controller(SabreController::class)->group(function(){
    Route::post('sabre/flight_search', 'flight_search');
});

/*
|--------------------------------------------------------------------------
| HOTELBEDS API ROUTES
|--------------------------------------------------------------------------
|
| These routes handle integration with the Hotelbeds API.
| Each route corresponds to a specific endpoint used to
| search and retrieve hotel data from Hotelbeds.
|
*/
Route::controller(HotelbedsController::class)->group(function(){
    Route::post('hotelbeds/hotel_search', 'hotel_search');
});

Route::controller(HotelbedsController::class)->group(function(){
    Route::post('hotelbeds/hotel_details', 'hotel_details');
});

Route::controller(HotelbedsController::class)->group(function(){
    Route::post('hotelbeds/hotel_booking', 'hotel_booking');
});

/*
|--------------------------------------------------------------------------
| Agoda API ROUTES
|--------------------------------------------------------------------------
|
| These routes handle integration with the Agoda API.
| Each route corresponds to a specific endpoint used to
| search and retrieve hotel data from Agoda.
|
*/
Route::controller(AgodaController::class)->group(function(){
    Route::post('agoda/hotel_search', 'hotel_search');
});


/*
|--------------------------------------------------------------------------
| WEBBEDS API ROUTES
|--------------------------------------------------------------------------
|
| These routes handle integration with the WebBeds API.
| Each route corresponds to a specific endpoint used to
| search and retrieve hotel data from WebBeds.
|
*/

Route::controller(WebbedsController::class)->group(function(){
    Route::post('webbeds/get_all_cities', 'get_all_cities');
});

Route::controller(WebbedsController::class)->group(function(){
    Route::middleware(\App\Http\Middleware\WebbedsApiLog::class)->post('webbeds/test_credentials', 'test_credentials');
});

Route::controller(WebbedsController::class)->group(function(){
    Route::middleware(\App\Http\Middleware\WebbedsApiLog::class)->post('webbeds/hotel_search', 'hotel_search');
});

Route::controller(WebbedsController::class)->group(function(){
    Route::middleware(\App\Http\Middleware\WebbedsApiLog::class)->post('webbeds/hotel_details', 'hotel_details');
});

Route::controller(WebbedsController::class)->group(function(){
    Route::middleware(\App\Http\Middleware\WebbedsApiLog::class)->post('webbeds/hotel_booking', 'hotel_booking');
});

Route::controller(WebbedsController::class)->group(function(){
    Route::middleware(\App\Http\Middleware\WebbedsApiLog::class)->post('webbeds/hotel_getrooms_block', 'hotel_getrooms_block');
});

Route::controller(WebbedsController::class)->group(function(){
    Route::middleware(\App\Http\Middleware\WebbedsApiLog::class)->post('webbeds/cancel_booking', 'hotel_cancel_booking');
});



/*
|--------------------------------------------------------------------------
| Duffel API ROUTES
|--------------------------------------------------------------------------
|
| These routes handle integration with the Duffel API.
| Each route corresponds to a specific endpoint used to
| search and retrieve flights data from Duffel.
|
*/
Route::controller(DuffelController::class)->group(function(){
    Route::post('duffel/flight_search', 'flight_search');
    Route::post('duffel/test_credentials', 'test_credentials');
});

Route::controller(DuffelController::class)->group(function(){
    Route::post('duffel/booking', 'booking');
});


/*
|--------------------------------------------------------------------------
| Amadeus Quick-Connect (AQC) API ROUTES
|--------------------------------------------------------------------------
|
| Enterprise REST/JSON flights: search, price, upsell, book, issue,
| order management, queues and NDC seat map.
|
*/
/*
| PKFARE (Signature V2): Shopping V10 (one-way / round trip), PrecisePricing V12, PreciseBooking V8, Cancel.
*/
Route::controller(\App\Http\Controllers\API\Flights\PkfareController::class)->prefix('pkfare')->group(function(){
    Route::post('test_credentials', 'test_credentials');
    Route::post('flight_search', 'flight_search');
    Route::post('flight_price', 'flight_price');
    Route::post('booking', 'booking');
    Route::post('cancel_order', 'cancel_order');
    Route::post('ancillary_pricing', 'ancillary_pricing');
    Route::post('issue_ticket', 'issue_ticket');
    Route::post('order_detail', 'order_detail');
});

Route::controller(AmadeusQuickConnectController::class)->prefix('amadeus_quick_connect')->group(function(){
    Route::post('test_credentials', 'test_credentials');
    Route::post('flight_search', 'flight_search');
    Route::post('flight_price', 'flight_price');
    Route::post('flight_upsell', 'flight_upsell');
    Route::post('flight_availability', 'flight_availability');
    Route::post('booking', 'booking');
    Route::post('issue_ticket', 'issue_ticket');
    Route::post('get_order', 'get_order');
    Route::post('get_order_by_pnr', 'get_order_by_pnr');
    Route::post('cancel_order', 'cancel_order');
    Route::post('patch_order', 'patch_order');
    Route::post('queue_list', 'queue_list');
    Route::post('seatmap_ndc', 'seatmap_ndc');
});

// Monthly WebBeds city/hotel import — hit by the server cron (secret token in the URL).
Route::get('cron/webbeds/city-import/{token}', [\App\Http\Controllers\Admin\WebbedsCityImportController::class, 'cron'])->name('cron.webbeds.city-import');

// PKFARE TicketIssuanceNotify_V4 (ticket issued / changed / rejected). URL to give PKFARE: {APP_URL}/api/webhooks/pkfare/ticket
Route::post('webhooks/pkfare/ticket', \App\Http\Controllers\Webhooks\PkfareTicketWebhookController::class)->name('webhooks.pkfare.ticket');
