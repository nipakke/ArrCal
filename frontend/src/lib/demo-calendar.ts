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

const GENRES = [
  'Drama',
  'Comedy',
  'Thriller',
  'Science Fiction',
  'Fantasy',
  'Mystery',
  'Documentary',
  'Adventure',
] as const;

const TAGS = ['Favorites', 'Watchlist', '4K', 'Classic', 'New Release'] as const;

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

function pickTags(rng: () => number): string[] {
  const first = pick(TAGS, rng);
  const second = pick(TAGS, rng);
  return first === second ? [first] : [first, second];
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

      entries.push({
        id: `${inst.id}:${i}:${releaseType}`,
        type: 'movie',
        instanceId: inst.id,
        status: pick(STATUS_POOL, rng),
        url: null,
        title: pick(MOVIE_TITLES, rng),
        date,
        releaseType,
        genres: [pick(GENRES, rng)],
        tags: pickTags(rng),
      });
    } else {
      const inst = pick(seriesInstances, rng);
      const episode = 1 + Math.floor(rng() * 12);

      entries.push({
        id: `${inst.id}:${i}`,
        type: 'episode',
        instanceId: inst.id,
        status: pick(STATUS_POOL, rng),
        url: null,
        title: `Episode ${episode}`,
        seriesTitle: pick(SERIES_TITLES, rng),
        season: 1 + Math.floor(rng() * 6),
        episode,
        // Midday UTC keeps the show on the same day in most timezones.
        airDateUtc: `${date}T12:00:00Z`,
        genres: [pick(GENRES, rng)],
        tags: pickTags(rng),
      });
    }
  }

  return { month, entries, services };
}
