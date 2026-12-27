import { formatLocalDate, msUntilLocalMidnight } from './calendar.js';

export function useToday(): { readonly value: string } {
  let today = $state(formatLocalDate(new Date()));

  $effect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;

    function schedule() {
      clearTimeout(timer);
      // Timers pause while the machine sleeps, so a long one would fire late.
      timer = setTimeout(tick, Math.min(msUntilLocalMidnight(), 60_000));
    }

    function tick() {
      today = formatLocalDate(new Date());
      schedule();
    }

    function handleVisibilityChange() {
      if (document.visibilityState === 'visible') {
        today = formatLocalDate(new Date());
        schedule();
      }
    }

    schedule();
    document.addEventListener('visibilitychange', handleVisibilityChange);

    return () => {
      clearTimeout(timer);
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    };
  });

  return {
    get value(): string {
      return today;
    },
  };
}
