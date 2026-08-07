{{-- Segmented pill tab control. Put the buttons/links inside as the slot, each
     with class "am-seg__btn" (+ "am-seg__btn--active" on the current one):
       <x-admin.mobile.segmented>
         <button class="am-seg__btn am-seg__btn--active" wire:click="...">Tab</button>
       </x-admin.mobile.segmented> --}}
<div {{ $attributes->merge(['class' => 'am-seg']) }}>
    {{ $slot }}
</div>
