<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->isApproved() ? 'APPROVED' : 'MOCKUP' }} Faktur Pajak {{ $invoice->invoice_no }}</title>
</head>
<body class="preview">
    @include('tax.special-morowali._document', ['invoice' => $invoice])
</body>
</html>
