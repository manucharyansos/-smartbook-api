<!doctype html>
<html lang="hy">
<head>
    <meta charset="utf-8" />
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color:#18231F;">
    <h2 style="margin:0 0 12px 0;">Նոր բիզնես է գրանցվել</h2>

    <p style="margin:0 0 16px 0;">
        <strong>{{ $business->name }}</strong>@if($categoryName) · {{ $categoryName }}@endif
    </p>

    <p style="margin:0 0 16px 0;">
        Հեռախոս՝ <a href="tel:{{ $business->phone }}">{{ $business->phone }}</a>
        · <a href="{{ $whatsappUrl }}">WhatsApp</a><br>
        Պատասխանատու՝ {{ $owner->name }}<br>
        Էլ. փոստ՝ <a href="mailto:{{ $owner->email }}">{{ $owner->email }}</a><br>
        Գրանցման եղանակ՝ {{ $registeredWith }}<br>
        Ժամանակ՝ {{ now('Asia/Yerevan')->format('d.m.Y H:i') }}
    </p>

    <p style="margin:0 0 16px 0;">
        Բիզնեսը կայքում կերևա, երբ ավարտի կարգավորումը (ծառայություն, հասցե, ժամեր)։
        Լավագույնը նույն օրը զանգահարելն է և օգնելը։
    </p>

    <p style="margin:0;"><a href="{{ $adminUrl }}">Բացել բիզնեսների ցանկը</a></p>
</body>
</html>
