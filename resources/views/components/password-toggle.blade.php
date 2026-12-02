@props(['for'])
<button type="button" class="btn btn-gs-ghost btn-icon gs-password-toggle" data-password-toggle
        aria-controls="{{ $for }}" aria-label="Mostrar senha" hidden>
    <x-icon name="eye" />
</button>
