<x-mail::message>
@if ($enquiry['type'] === 'sell')
# Someone wants to sell their car

**{{ $enquiry['name'] }}** asked for an offer through "Sell your car". Call them on **{{ $enquiry['phone'] }}**.

<x-mail::table>
| | |
|:--|:--|
| Make and model | {{ $enquiry['brand'] }} {{ $enquiry['model'] }} |
| First registered | {{ $enquiry['year'] }} |
| Mileage | {{ number_format((int) $enquiry['mileage'], 0, '.', ',') }} km |
| Fuel | {{ ucfirst($enquiry['fuel']) }} |
| Gearbox | {{ ucfirst($enquiry['gearbox']) }} |
</x-mail::table>

@if (filled($enquiry['notes'] ?? null))
**Notes from the seller**

{{ $enquiry['notes'] }}
@endif
@else
# A question about the {{ $enquiry['car_name'] }}

**{{ $enquiry['name'] }}** asked on the car's page. Call them back on **{{ $enquiry['phone'] }}**.

<x-mail::panel>
{{ $enquiry['message'] }}
</x-mail::panel>

**Salesperson for this car:** {{ $enquiry['salesperson'] ?: 'Not assigned' }}

@if ($enquiry['car_url'])
<x-mail::button :url="$enquiry['car_url']">
Open the car's page
</x-mail::button>
@endif
@endif

Sent from the Riva Motors website
</x-mail::message>
