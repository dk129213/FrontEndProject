@php
    $buyer = $sale['buyer'];
    $car = $sale['car'];
    $title = $car['title'] ?? trim(($car['brand'] ?? '').' '.($car['model'] ?? ''));
    $date = \Illuminate\Support\Carbon::parse($sale['requested_at'] ?? 'now')->timezone('Europe/Zagreb')->format('j M Y, H:i');
    $dealer = config('riva.dealer');
@endphp
<x-mail::message>
@if ($forTeam)
# New order {{ $sale['id'] }}

{{ $buyer['first_name'] }} {{ $buyer['last_name'] }} has paid for the **{{ $title }}** online. The car is now reserved.

**Buyer:** {{ $buyer['first_name'] }} {{ $buyer['last_name'] }}, {{ $buyer['phone'] }}, {{ $buyer['email'] }}<br>
**Salesperson:** {{ $sale['salesperson']['name'] ?? 'Not assigned yet' }}

Reply to this email to write to the buyer.
@else
# Your car is reserved

Thanks, {{ $buyer['first_name'] }}. We have your payment for the **{{ $title }}** and the car is now reserved for you. Keep this email as your receipt.
@endif

<x-mail::table>
| | |
|:--|--:|
| Order number | {{ $sale['id'] }} |
| Date | {{ $date }} |
| {{ $title }}{{ ! empty($car['variant']) ? ', '.$car['variant'] : '' }} | {{ euro($sale['base_car_price']) }} |
@foreach ($sale['additions'] ?? [] as $addition)
| {{ $addition['name'] }} | {{ euro($addition['price_at_purchase']) }} |
@endforeach
| **Total paid** | **{{ euro($sale['total_price']) }}** |
| VAT included | {{ euro($sale['vat_included'] ?? 0) }} |
| Payment reference | {{ $sale['payment_reference'] ?? '' }} |
</x-mail::table>

@unless ($forTeam)
## What happens next

1. **We call you.** {{ $sale['salesperson']['name'] ?? 'Your salesperson' }} rings within one working day to agree a collection time.
2. **We prepare the car.** Extras are fitted and the car is cleaned and registered in your name.
3. **You drive it home.** Bring your ID and driving licence to the showroom.

@if (! empty($car['links']['web']))
<x-mail::button :url="$car['links']['web']">
See the car
</x-mail::button>
@endif

Questions? Reply to this email or call us on {{ $dealer['phone'] }}.
@endunless

{{ $dealer['name'] }}<br>
{{ $dealer['street'] }}, {{ $dealer['postcode'] }} {{ $dealer['city'] }}
</x-mail::message>
