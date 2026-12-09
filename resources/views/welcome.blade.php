{{--
    Temporary placeholder. The real home route (DashboardController@index) is owned by the
    backend (architecture §5.1); until it is wired, "/" is still mapped to this view.
    This removes the Vite/Tailwind skeleton without changing routes/web.php.
--}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="0; url={{ url('/login') }}">
    <title>GTFT HSE-COD</title>
</head>
<body>
    <p><a href="{{ url('/login') }}">GTFT HSE-COD</a></p>
</body>
</html>
