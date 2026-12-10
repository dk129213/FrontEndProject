<?php

namespace App\Http\Controllers;

use App\Support\Catalog;
use App\Support\Email;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * "Sell your car" requests and questions about a car, emailed to the dealership's inbox.
 * The forms post here when the site has mail settings; the static copy only says thanks.
 */
class EnquiryController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        abort_unless(Email::enabled(), 404);

        $type = $request->input('type');
        // "85 000 km" and "85,000" are fine: only the digits count
        foreach (['year', 'mileage'] as $number) {
            if (is_string($request->input($number))) {
                $request->merge([$number => preg_replace('/\D/', '', $request->input($number))]);
            }
        }
        $rules = [
            'type' => ['required', 'in:sell,question'],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'min:6', 'max:30', 'regex:/^[0-9 +()\/.-]+$/'],
        ] + ($type === 'sell' ? [
            'brand' => ['required', 'string', 'max:40'],
            'model' => ['required', 'string', 'max:60'],
            'year' => ['required', 'integer', 'between:1950,'.(date('Y') + 1)],
            'mileage' => ['required', 'integer', 'between:0,2000000'],
            'fuel' => ['required', 'string', 'max:20'],
            'gearbox' => ['required', 'in:manual,automatic'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ] : [
            'car' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(['error' => [
                'code' => 'validation_failed',
                'message' => $validator->errors()->first(),
                'details' => $validator->errors()->toArray(),
            ]], 422);
        }
        $enquiry = $validator->validated();

        if ($type === 'question') {
            $car = Catalog::find($enquiry['car']);
            if (! $car) {
                return response()->json(['error' => ['code' => 'car_not_found', 'message' => 'This car is no longer listed.']], 404);
            }
            $enquiry += [
                'car_name' => $car['name'],
                'car_url' => url($car['url']),
                'salesperson' => trim(($car['salesman']['first_name'] ?? '').' '.($car['salesman']['last_name'] ?? '')),
            ];
        }

        try {
            Email::enquiry($enquiry);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => [
                'code' => 'not_sent',
                'message' => 'Your message could not be sent just now. Please call us on '.config('riva.dealer.phone').'.',
            ]], 503);
        }

        return response()->json(['data' => ['sent' => true]], 201);
    }
}
