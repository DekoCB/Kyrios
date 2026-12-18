{{-- Lista desplegable: $name, $pares [[valor, etiqueta]], $actual, $clase, $modelo (x-model) opcional --}}
<select name="{{ $name }}" class="{{ $clase }} bg-white" @if($modelo ?? null) x-model="{{ $modelo }}" @endif>
    <option value="">—</option>
    @foreach($pares as [$valor, $etiqueta])
        <option value="{{ $valor }}" @selected(!($modelo ?? null) && (string) ($actual ?? '') === $valor)>{{ $etiqueta }}</option>
    @endforeach
</select>
