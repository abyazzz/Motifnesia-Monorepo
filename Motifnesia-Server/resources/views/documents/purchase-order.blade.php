<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Purchase Order {{ $procurement->procurement_number }}</title>
    <style>
        @page { margin: 36pt; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #172033; }
        header { border-bottom: 2pt solid #a5741d; margin-bottom: 24pt; padding-bottom: 12pt; }
        .brand { font-size: 23pt; font-weight: bold; color: #172033; }
        .store { color: #596579; }
        h1 { font-size: 16pt; margin: 20pt 0 8pt; }
        p { margin: 5pt 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 18pt; table-layout: fixed; }
        th, td { border: .6pt solid #d0d6df; padding: 7pt; vertical-align: top; overflow-wrap: break-word; }
        th { background: #1f2937; color: white; font-weight: bold; }
        .num { text-align: right; }
        .total { margin-top: 10pt; text-align: right; font-weight: bold; }
        .note { margin-top: 22pt; overflow-wrap: break-word; }
        .sku { color: #596579; font-size: 8pt; }
    </style>
</head>
<body>
    <header>
        <div class="brand">MotifNesia</div>
        <div class="store">Toko Viera</div>
    </header>

    <h1>Purchase Order</h1>
    <p>No. pengadaan {{ $procurement->id }} · {{ $procurement->procurement_number }}</p>
    <p>{{ $procurement->created_at->timezone('Asia/Jakarta')->format('H:i · d/m/Y') }} WIB</p>

    <table>
        <thead>
            <tr>
                <th style="width: 8%;">No.</th>
                <th style="width: 35%;">Produk</th>
                <th style="width: 18%;">Jenis Lengan</th>
                @foreach($sizes as $size)
                    <th class="num">{{ $size }}</th>
                @endforeach
                <th class="num" style="width: 12%;">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($procurement->items as $item)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        {{ $item->produk?->nama_produk ?? 'Produk #'.$item->produk_id }}
                        @if($item->produk?->sku)
                            <div class="sku">{{ $item->produk->sku }}</div>
                        @endif
                    </td>
                    <td>{{ ucfirst($item->jenis_lengan) }}</td>
                    @foreach($sizes as $size)
                        <td class="num">{{ $item->sizeQuantities()[$size] }}</td>
                    @endforeach
                    <td class="num">{{ $item->total_qty }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="total">Total Qty {{ $procurement->total_qty }} pcs</p>

    @if($procurement->note)
        <div class="note">
            <strong>Catatan Pengadaan</strong>
            <p>{!! nl2br(e($procurement->note)) !!}</p>
        </div>
    @endif
</body>
</html>
