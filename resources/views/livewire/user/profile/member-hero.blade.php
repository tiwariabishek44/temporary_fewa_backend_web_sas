{{--
    Livewire host for the member hero.

    The markup lives in the shared <x-public.member-hero> Blade component so every
    surface renders an identical hero. This wrapper exists for the EDITABLE mode:
    the cover and avatar croppers inside the hero call component.upload() on THIS
    component (they find it via $root.closest('[wire:id]')), which persists each
    image on its own — see App\Livewire\User\Profile\MemberHero.

    Rendering a Livewire component here is also what pulls Alpine into the You
    shell, which layouts/you deliberately does not load itself. The cropper is
    Alpine (x-data + x-teleport) + Phosphor; without a Livewire component on the
    response its buttons would render and silently do nothing.
--}}
<div>
    <x-public.member-hero :editable="$editable" />
</div>
