<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('Label') }} {{ $document->barcode_id }}</title>
        <style>
            * { box-sizing: border-box; }
            body {
                font-family: Arial, Helvetica, sans-serif;
                margin: 0;
                padding: 24px;
                background: #f3f4f6;
                color: #111827;
            }
            .toolbar {
                max-width: 360px;
                margin: 0 auto 16px;
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 12px;
            }
            .toolbar a,
            .toolbar button {
                font-size: 14px;
                padding: 8px 14px;
                border-radius: 6px;
                border: 1px solid #d1d5db;
                background: #ffffff;
                color: #374151;
                cursor: pointer;
                text-decoration: none;
            }
            .label {
                width: 320px;
                margin: 0 auto;
                padding: 16px;
                background: #ffffff;
                border: 1px solid #d1d5db;
                border-radius: 8px;
                text-align: center;
            }
            .label img {
                width: 220px;
                height: 220px;
                display: block;
                margin: 0 auto;
            }
            .barcode {
                margin-top: 10px;
                font-family: "Courier New", monospace;
                font-size: 18px;
                font-weight: 700;
                letter-spacing: 0.5px;
            }
            .subject {
                margin-top: 6px;
                font-size: 12px;
                line-height: 1.4;
                color: #374151;
            }
            @media print {
                body { background: #ffffff; padding: 0; }
                .toolbar { display: none; }
                .label { border: none; border-radius: 0; }
            }
        </style>
    </head>
    <body>
        <div class="toolbar">
            <a href="{{ route('documents.show', $document) }}">{{ __('Back') }}</a>
            <button type="button" onclick="window.print()">{{ __('Print') }}</button>
        </div>

        <div class="label">
            <img src="{{ route('documents.qr', $document) }}" alt="{{ __('QR code') }}">
            <div class="barcode">{{ $document->barcode_id }}</div>
            <div class="subject">{{ $document->subject }}</div>
        </div>
    </body>
</html>
