<svelte:window onclick={handleClick} onkeydown={handleKeydown} />

<details class="dropdown dropdown-end min-w-0" bind:this={container}>
  <summary
    bind:this={trigger}
    class="btn btn-sm {active() ? 'btn-active' : ''} min-w-0 max-w-full list-none [&::-webkit-details-marker]:hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
  >
    <span class="truncate">{label()}</span>
    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ml-1 shrink-0 opacity-50" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
  </summary>

  <div class="dropdown-content bg-base-200 rounded-box z-30 w-52 max-w-[calc(100vw-2rem)] max-h-[calc(100dvh-15rem)] overflow-y-auto overscroll-contain p-2 shadow mt-1 flex flex-col gap-1">
    <fieldset class="flex flex-col gap-0.5">
      <legend class="text-xs font-semibold uppercase opacity-40 px-2 pt-1 pb-0.5">View</legend>
      {#each views as v}
        <label class="flex items-center gap-2 w-full text-sm max-md:text-base max-md:min-h-11 px-3 py-1.5 rounded hover:bg-base-300 transition-colors cursor-pointer">
          <input
            type="radio"
            class="radio radio-xs radio-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            name="arrcal-view"
            value={v.value}
            checked={settings.view === v.value}
            onchange={() => select({ view: v.value })}
          />
          <span>{v.label}</span>
        </label>
      {/each}
    </fieldset>

    <fieldset class="flex flex-col gap-0.5 border-t border-base-300 pt-1 mt-1">
      <legend class="text-xs font-semibold uppercase opacity-40 px-2 pt-1 pb-0.5">Source</legend>
      {#each serviceOptions as s}
        <label class="flex items-center gap-2 w-full text-sm max-md:text-base max-md:min-h-11 px-3 py-1.5 rounded hover:bg-base-300 transition-colors cursor-pointer">
          <input
            type="radio"
            class="radio radio-xs radio-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            name="arrcal-service"
            value={s.value}
            checked={settings.service === s.value}
            onchange={() => select({ service: s.value })}
          />
          <span class="truncate">{s.label}</span>
        </label>
      {/each}
    </fieldset>

    <fieldset class="flex flex-col gap-0.5 border-t border-base-300 pt-1 mt-1">
      <legend class="text-xs font-semibold uppercase opacity-40 px-2 pt-1 pb-0.5">Status</legend>
      {#each statusOptions as st}
        <label class="flex items-center gap-2 w-full text-sm max-md:text-base max-md:min-h-11 px-3 py-1.5 rounded hover:bg-base-300 transition-colors cursor-pointer">
          <input
            type="radio"
            class="radio radio-xs radio-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            name="arrcal-status"
            value={st.value}
            checked={settings.status === st.value}
            onchange={() => select({ status: st.value })}
          />
          <span>{st.label}</span>
        </label>
      {/each}
    </fieldset>

    {#if tags.length > 0 || tag !== ALL_FILTER}
      <fieldset class="flex flex-col gap-0.5 border-t border-base-300 pt-1 mt-1">
        <legend class="text-xs font-semibold uppercase opacity-40 px-2 pt-1 pb-0.5">Tag</legend>
        <select
          class="select select-sm w-full text-sm"
          aria-label="Tag"
          value={tag}
          onchange={(e) => onTagChange?.(e.currentTarget.value)}
        >
          <option value={ALL_FILTER}>All tags</option>
          {#each tagChoices as option (option)}
            <option value={option}>{option}</option>
          {/each}
        </select>
      </fieldset>
    {/if}

    <fieldset class="flex flex-col gap-0.5 border-t border-base-300 pt-1 mt-1">
      <legend class="text-xs font-semibold uppercase opacity-40 px-2 pt-1 pb-0.5">Week start</legend>
      {#each weekStarts as w}
        <label class="flex items-center gap-2 w-full text-sm max-md:text-base max-md:min-h-11 px-3 py-1.5 rounded hover:bg-base-300 transition-colors cursor-pointer">
          <input
            type="radio"
            class="radio radio-xs radio-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            name="arrcal-week-start"
            value={w.value}
            checked={settings.weekStart === w.value}
            onchange={() => select({ weekStart: w.value })}
          />
          <span>{w.label}</span>
        </label>
      {/each}
    </fieldset>

    <fieldset class="flex flex-col gap-0.5 border-t border-base-300 pt-1 mt-1">
      <legend class="text-xs font-semibold uppercase opacity-40 px-2 pt-1 pb-0.5">Theme</legend>
      {#each themes as t}
        <label class="flex items-center gap-2 w-full text-sm max-md:text-base max-md:min-h-11 px-3 py-1.5 rounded hover:bg-base-300 transition-colors cursor-pointer">
          <input
            type="radio"
            class="radio radio-xs radio-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            name="arrcal-theme"
            value={t.value}
            checked={settings.theme === t.value}
            onchange={() => select({ theme: t.value })}
          />
          <span>{t.label}</span>
        </label>
      {/each}
    </fieldset>
  </div>
</details>

<script lang="ts">
  import type { ServiceStatus } from '../lib/api.js';
  import { STATUS_DISPLAY } from '../lib/display.js';
  import { ALL_FILTER, withSelectedOption } from '../lib/filters.js';
  import {
    STATUS_VALUES,
    type ServiceFilter,
    type Settings,
    type StatusFilter,
    type ThemeSetting,
    type ViewMode,
    type WeekStartSetting,
  } from '../lib/settings.js';

  let container: HTMLDetailsElement;
  let trigger: HTMLElement;

  let {
    settings,
    radarrInstances = [] as ServiceStatus[],
    sonarrInstances = [] as ServiceStatus[],
    tag = ALL_FILTER,
    tags = [] as string[],
    onTagChange,
    onchange,
  }: {
    settings: Settings;
    radarrInstances?: ServiceStatus[];
    sonarrInstances?: ServiceStatus[];
    tag?: string;
    tags?: string[];
    onTagChange?: (value: string) => void;
    onchange?: (patch: Partial<Settings>) => void;
  } = $props();

  let tagChoices = $derived(withSelectedOption(tags, tag));

  function label(): string {
    const parts: string[] = [settings.view === 'month' ? 'Month' : 'Agenda'];

    if (settings.service !== 'all') {
      const allInstances = [...sonarrInstances, ...radarrInstances];
      const inst = allInstances.find((i) => i.id === settings.service);
      parts.push(inst?.label ?? settings.service);
    }

    if (settings.status !== 'all') {
      parts.push(STATUS_DISPLAY[settings.status].label);
    }

    if (tag !== ALL_FILTER) parts.push(tag);
    return parts.join(' · ');
  }

  function active(): boolean {
    return (
      settings.service !== 'all' ||
      settings.status !== 'all' ||
      tag !== ALL_FILTER
    );
  }

  function select(partial: Partial<Settings>) {
    onchange?.(partial);
  }

  function handleClick(e: MouseEvent) {
    if (container.open && !container.contains(e.target as Node)) {
      container.open = false;
    }
  }

  function handleKeydown(e: KeyboardEvent) {
    if (e.key === 'Escape' && container.open) {
      e.preventDefault();
      container.open = false;
      trigger.focus();
    }
  }

  const views: { value: ViewMode; label: string }[] = [
    { value: 'month', label: 'Month' },
    { value: 'agenda', label: 'Agenda' },
  ];

  const statusOptions: { value: StatusFilter; label: string }[] = [
    { value: 'all', label: 'All statuses' },
    ...STATUS_VALUES.filter((value): value is Exclude<StatusFilter, 'all'> => value !== 'all').map((value) => ({
      value,
      label: STATUS_DISPLAY[value].label,
    })),
  ];

  const weekStarts: { value: WeekStartSetting; label: string }[] = [
    { value: 'auto', label: 'Automatic' },
    { value: 'sunday', label: 'Sunday' },
    { value: 'monday', label: 'Monday' },
  ];

  const themes: { value: ThemeSetting; label: string }[] = [
    { value: 'dark', label: 'Dark' },
    { value: 'light', label: 'Light' },
    { value: 'system', label: 'System' },
  ];

  let serviceOptions = $derived<{ value: ServiceFilter; label: string }[]>([
    { value: 'all', label: 'All sources' },
    ...radarrInstances.map((inst) => ({
      value: inst.id,
      label: inst.label ?? 'Radarr',
    })),
    ...sonarrInstances.map((inst) => ({
      value: inst.id,
      label: inst.label ?? 'Sonarr',
    })),
  ]);
</script>
