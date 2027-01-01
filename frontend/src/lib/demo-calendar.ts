import type {
  CalendarResponse,
  MediaStatus,
  ReleaseType,
  ServiceStatus,
} from './api.js';

const MOVIE_TITLES = [
  'The Lantern of Vellamoor',
  'The Brassfire Orchard',
  'Nine Kites over Corranth',
  'The Hourglass of Thistlemore',
  'The Saltglass Wake',
  'The Apiary of Small Hours',
  'Ferrous Tidewater',
  'The Orrery of Small Maps',
  'Wintering in Calderwick',
  'The Glasshouse at Ashfen',
  'A Compass of Cinders',
  "The Tinsmith's Reliquary",
] as const;

const SERIES_TITLES = [
  'Ossenfirth',
  'The Quillvane Ledger',
  'Glasswold Harbor',
  'Kestrel & Kerosene',
  'The Lanternfish Almanac',
  'Marrowfen Lane',
  'The Harkenford Meridian',
  'Cinderlight Ferry',
  'The Dusklight Cartographers',
  'Wrenmoor',
] as const;

const RELEASE_TYPES: ReleaseType[] = ['cinema', 'digital', 'physical'];

const STATUS_POOL: MediaStatus[] = ['downloaded', 'downloading', 'queued', 'upcoming', 'missing'];

const DEMO_SERVICES = [
  { id: 'radarr-hd', type: 'radarr', label: 'HD Movies' },
  { id: 'radarr-4k', type: 'radarr', label: '4K Movies' },
  { id: 'sonarr-main', type: 'sonarr', label: 'Main TV' },
  { id: 'sonarr-anime', type: 'sonarr', label: 'Anime TV' },
] as const satisfies readonly Pick<ServiceStatus, 'id' | 'type' | 'label'>[];

/** Deterministic DJB2-style string hash producing a non-negative 32-bit integer. */
function hashMonth(month: string): number {
  let hash = 5381;
  for (let i = 0; i < month.length; i++) {
    hash = ((hash << 5) + hash) ^ month.charCodeAt(i);
    hash |= 0;
  }
  return Math.abs(hash);
}

/** Seeded linear congruential RNG; the same seed yields the same sequence. */
function createRng(seed: number): () => number {
  let state = (seed * 1103515245 + 12345) & 0x7fffffff;
  return () => {
    state = (state * 1103515245 + 12345) & 0x7fffffff;
    return state / 0x80000000;
  };
}

function pick<T>(arr: readonly T[], rng: () => number): T {
  return arr[Math.floor(rng() * arr.length)];
}

const COVER_PALETTES = [
  ['#1e1b4b', '#818cf8'],
  ['#3b0764', '#e879f9'],
  ['#134e4a', '#2dd4bf'],
  ['#7c2d12', '#fb923c'],
] as const;

function hashString(value: string): number {
  let hash = 5381;
  for (let i = 0; i < value.length; i++) {
    hash = ((hash << 5) + hash) ^ value.charCodeAt(i);
    hash |= 0;
  }
  return Math.abs(hash);
}

/** Inline SVG data URI so demo covers never make a network request. */
function demoCoverUrl(title: string): string {
  const index = hashString(title) % COVER_PALETTES.length;
  const [from, to] = COVER_PALETTES[index];
  const svg =
    `<svg xmlns="http://www.w3.org/2000/svg" width="160" height="240" viewBox="0 0 160 240">` +
    `<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">` +
    `<stop offset="0" stop-color="${from}"/><stop offset="1" stop-color="${to}"/>` +
    `</linearGradient></defs>` +
    `<rect width="160" height="240" fill="url(#g)"/>` +
    `<circle cx="118" cy="58" r="30" fill="#ffffff" fill-opacity="0.22"/>` +
    `<path d="M0 190 L48 132 L88 176 L116 148 L160 198 L160 240 L0 240 Z" fill="#000000" fill-opacity="0.28"/>` +
    `</svg>`;
  return `data:image/svg+xml,${encodeURIComponent(svg)}`;
}

function formatDate(y: number, m: number, d: number): string {
  return `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

/**
 * Generate deterministic mock calendar data for a given month.
 * Same `month` argument always returns identical data, with no side effects,
 * no Math.random and no network calls.
 */
export function generateDemoCalendar(month: string): CalendarResponse {
  const rng = createRng(hashMonth(month));

  const [y, m] = month.split('-').map(Number);
  const daysInMonth = new Date(Date.UTC(y, m, 0)).getUTCDate();

  const fetchedAt = `${month}-01T00:00:00Z`;
  const services: ServiceStatus[] = DEMO_SERVICES.map((service) => ({
    ...service,
    enabled: true,
    error: null,
    fetchedAt,
    refreshing: false,
  }));
  const movieInstances = services.filter((service) => service.type === 'radarr');
  const seriesInstances = services.filter((service) => service.type === 'sonarr');

  const entryCount = 8 + Math.floor(rng() * 8);
  const entries: CalendarResponse['entries'] = [];

  for (let i = 0; i < entryCount; i++) {
    const date = formatDate(y, m, 1 + Math.floor(rng() * daysInMonth));
    const isMovie = rng() < 0.5;

    if (isMovie) {
      const inst = pick(movieInstances, rng);
      const releaseType = pick(RELEASE_TYPES, rng);
      const title = pick(MOVIE_TITLES, rng);

      entries.push({
        id: `${inst.id}:${i}:${releaseType}`,
        type: 'movie',
        instanceId: inst.id,
        status: pick(STATUS_POOL, rng),
        url: null,
        coverUrl: demoCoverUrl(title),
        title,
        date,
        releaseType,
      });
    } else {
      const inst = pick(seriesInstances, rng);
      const episode = 1 + Math.floor(rng() * 12);
      const seriesTitle = pick(SERIES_TITLES, rng);

      entries.push({
        id: `${inst.id}:${i}`,
        type: 'episode',
        instanceId: inst.id,
        status: pick(STATUS_POOL, rng),
        url: null,
        coverUrl: demoCoverUrl(seriesTitle),
        title: `Episode ${episode}`,
        seriesTitle,
        seriesId: SERIES_TITLES.indexOf(seriesTitle) + 1,
        season: 1 + Math.floor(rng() * 6),
        episode,
        // Midday UTC keeps the show on the same day in most timezones.
        airDateUtc: `${date}T12:00:00Z`,
      });
    }
  }

  const mergeInst = seriesInstances[0];
  const mergeTitle = SERIES_TITLES[0];
  const mergeDate = formatDate(y, m, Math.min(14, daysInMonth));
  const mergeSeriesId = SERIES_TITLES.indexOf(mergeTitle) + 1;
  entries.push(
    {
      id: `${mergeInst.id}:demo-merge-1`,
      type: 'episode',
      instanceId: mergeInst.id,
      status: 'downloaded',
      url: null,
      coverUrl: demoCoverUrl(mergeTitle),
      title: 'Episode 1',
      seriesTitle: mergeTitle,
      seriesId: mergeSeriesId,
      season: 1,
      episode: 1,
      airDateUtc: `${mergeDate}T20:00:00Z`,
    },
    {
      id: `${mergeInst.id}:demo-merge-2`,
      type: 'episode',
      instanceId: mergeInst.id,
      status: 'upcoming',
      url: null,
      coverUrl: demoCoverUrl(mergeTitle),
      title: 'Episode 2',
      seriesTitle: mergeTitle,
      seriesId: mergeSeriesId,
      season: 1,
      episode: 2,
      airDateUtc: `${mergeDate}T20:00:00Z`,
    },
  );

  return { month, entries, services };
}
