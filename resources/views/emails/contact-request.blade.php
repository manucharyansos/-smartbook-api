<!doctype html>
<html lang="hy">
<head>
    <meta charset="utf-8" />
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color:#18231F;">
    <h2 style="margin:0 0 12px 0;">Նոր հարցում «Կապ» էջից</h2>

    <p style="margin:0 0 16px 0;">
        Անուն՝ {{ $contactRequest->name }}<br>
        @if($contactRequest->phone)
            Հեռախոս՝ <a href="tel:{{ $contactRequest->phone }}">{{ $contactRequest->phone }}</a><br>
        @endif
        @if($contactRequest->email)
            Էլ. փոստ՝ <a href="mailto:{{ $contactRequest->email }}">{{ $contactRequest->email }}</a><br>
        @endif
    </p>

    {{-- $contactRequest->message, not $message: Laravel gives every mail view its own $message. --}}
    <p style="margin:0; white-space:pre-line;">{{ $contactRequest->message }}</p>
</body>
</html>
