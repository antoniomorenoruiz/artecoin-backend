<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Contacto web</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; line-height: 1.45; }
        h2 { font-size: 18px; margin: 0 0 16px; }
        table { border-collapse: collapse; width: 100%; max-width: 640px; }
        th, td { text-align: left; vertical-align: top; padding: 8px 10px; border-bottom: 1px solid #e5e7eb; }
        th { width: 28%; font-weight: 600; background: #f9fafb; }
    </style>
</head>
<body>
    <h2>Nuevo mensaje desde artecoin.es (formulario contacto)</h2>
    <table>
        @foreach ($rows as $label => $value)
            <tr>
                <th scope="row">{{ $label }}</th>
                <td>{!! nl2br(e($value)) !!}</td>
            </tr>
        @endforeach
    </table>
</body>
</html>