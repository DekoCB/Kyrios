<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
<style>
/* Carlito = clon libre de Calibri, la tipografía de la ficha original (se registra en FuentesPdf) */
/* sin «*»: un margin:0 universal anula el margen de @page en dompdf */
body, div, p, h1, h2, table, td, th, img, ul, li { margin: 0; padding: 0; box-sizing: border-box; }
@page { margin: 41mm 20mm 40mm 21mm; }
body { font-family: Carlito, Calibri, sans-serif; font-size: 9.5pt; color: #000; }

/* Banda gris con el logo y pie con la web, en cada hoja */
.enc { position: fixed; top: -41mm; left: -21mm; width: 210mm; height: 36mm; }
.enc .banda { position: absolute; top: 9.2mm; left: 0; width: 210mm; height: 19.5mm; background: #efefef; }
.enc img { position: absolute; left: 13.5mm; top: 11.5mm; height: 15.5mm; }
.pie { position: fixed; top: 233mm; left: 0; width: 171mm; border-top: 2px solid #000; padding-top: 2mm; text-align: right; font-size: 8.5pt; }

.ficha { page-break-after: always; }
.ficha:last-child { page-break-after: auto; }
h1.titulo { font-size: 14.5pt; padding: 0 0 0.8mm; border-bottom: 2px solid #000; margin-bottom: 1.2mm; }
.sellos { text-align: left; margin: 1.5mm 0 0 1mm; height: 8mm; }
.sellos img { height: 6.5mm; margin-right: 1.2mm; }
.sellos img { max-width: none; max-height: none; margin: 0 1.2mm 0 0; }

table.cuerpo { width: 100%; border-collapse: collapse; }
table.cuerpo > tbody > tr > td { vertical-align: top; }
td.izq { width: 65mm; padding-right: 4mm; text-align: center; }
td.izq img.foto { max-width: 36mm; max-height: 38mm; margin: 4mm 0 0; }
.sin-foto { border: 1px dashed #bbb; color: #999; padding: 18mm 0; font-size: 8.5pt; }

.barra { background: #dedede; font-weight: bold; font-size: 8.5pt; padding: 0.9mm 2mm; margin-bottom: 1.5mm; }
.aplic { font-size: 8.5pt; line-height: 1.32; text-align: justify; height: 31mm; padding: 0 1mm; border-bottom: 1px solid #000; margin-bottom: 1.5mm; }
.espec { height: 122mm; border-bottom: 1px solid #000; }
table.spec { width: 100%; border-collapse: collapse; }
table.spec td { font-size: 9pt; padding: 0.7mm 2mm; border-bottom: 1px solid #e3e3e3; vertical-align: top; }
table.spec td.e { width: 30mm; font-weight: bold; }
.sin-datos { font-size: 8.5pt; color: #777; padding: 2mm; }
</style>
</head>
<body>

@php
    $logo = \App\Models\Empresa::logoDocumentoDataUri($empresa ?? null);
    $web = preg_replace('#^https?://#', '', ($empresa->web ?? '') ?: 'www.kyrios.com.pe');
    $web = preg_replace('#^www\.#', '', $web);
    // Una hoja por producto (y variante): [titulo, fotos, filas, aplicaciones, sello]. Las arma el controlador; sin ellas, las de la cotización.
    $fichas = $fichas ?? \App\Support\FichaTecnica::deCotizacion($cotizacion);
@endphp

<div class="enc"><div class="banda"></div>@if($logo)<img src="{{ $logo }}" alt="Kyrios">@endif</div>
<div class="pie">Website: {{ $web }}</div>

@foreach($fichas as $f)
    <div class="ficha">
        <h1 class="titulo">{{ $f['titulo'] }}</h1>

        <table class="cuerpo">
            <tr>
                <td class="izq">
                    <div class="sellos">@if($f['sello'])<img src="{{ public_path('img/proforma/sello-led.png') }}" alt="LED">@endif</div>
                    @forelse($f['fotos'] as $foto)<img class="foto" src="{{ $foto }}" alt="">@empty<div class="sin-foto">Sin foto</div>@endforelse
                </td>
                <td>
                    <div class="barra">Aplicaciones</div>
                    <div class="aplic">{{ $f['aplicaciones'] ?: '—' }}</div>

                    <div class="barra">Especificaciones técnicas</div>
                    <div class="espec">
                    @if($f['filas'])
                        <table class="spec">
                            @foreach($f['filas'] as $etiqueta => $valor)
                                <tr><td class="e">{{ $etiqueta }}:</td><td>{{ $valor }}</td></tr>
                            @endforeach
                        </table>
                    @else
                        <p class="sin-datos">Sin características técnicas registradas.</p>
                    @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>
@endforeach

</body>
</html>
