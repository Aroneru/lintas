<x-mail::message>
{{ $intro }}

<x-mail::button :url="$url" color="success">
{{ $button }}
</x-mail::button>

{{ $outro }}

<x-slot:subcopy>
{{ __('mail.link_help') }} <span class="break-all">[{{ $url }}]({{ $url }})</span>

{{ __('app.notice') }}
</x-slot:subcopy>
</x-mail::message>
