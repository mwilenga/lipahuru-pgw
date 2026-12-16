<x-mail::message>
# LipaHuru login code

Hi {{ $userName }},

Use this code to finish signing in to LipaHuru:

**{{ $code }}**

This code expires in {{ $expiresInMinutes }} minutes. If you did not try to sign in, you can ignore this email.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
