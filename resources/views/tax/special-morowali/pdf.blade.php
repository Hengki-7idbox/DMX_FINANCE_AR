<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Faktur Pajak {{ $invoice->invoice_no }}</title>
</head>
<body class="pdf">
    @include('tax.special-morowali._document', ['invoice' => $invoice])
</body>
</html>
