const DRAFT_KEY = "speleo_diary_draft_v1";
const MAX_PHOTO_EDGE = 2000;
const RESIZE_THRESHOLD_BYTES = Math.round(1.2 * 1024 * 1024);
const COORD_RE = /(-?\d{1,2}\.\d{3,})\s*[,;]\s*(-?\d{1,3}\.\d{3,})/;

export function parseCoords(text: string): { lat: number; lon: number } | null {
  const m = text.match(COORD_RE);
  if (!m) return null;
  const lat = Number(m[1]);
  const lon = Number(m[2]);
  if (!Number.isFinite(lat) || !Number.isFinite(lon) || Math.abs(lat) > 90 || Math.abs(lon) > 180) {
    return null;
  }
  return { lat, lon };
}

export function formatCoords(lat: number, lon: number): string {
  return `${lat.toFixed(5)}, ${lon.toFixed(5)}`;
}

export function mergeCoordsIntoPosition(position: string, lat: number, lon: number): string {
  const formatted = formatCoords(lat, lon);
  const trimmed = position.trim();
  if (!trimmed) return formatted;
  const updated = COORD_RE.test(trimmed)
    ? trimmed.replace(COORD_RE, formatted)
    : `${trimmed} (${formatted})`;
  return updated.slice(0, 300);
}

export function getCurrentCoords(): Promise<{ lat: number; lon: number; accuracy: number }> {
  return new Promise((resolve, reject) => {
    if (typeof navigator === "undefined" || !navigator.geolocation) {
      reject(new Error("Tento prehliadač nepodporuje určovanie polohy (GPS)."));
      return;
    }
    navigator.geolocation.getCurrentPosition(
      pos => {
        resolve({
          lat: pos.coords.latitude,
          lon: pos.coords.longitude,
          accuracy: pos.coords.accuracy,
        });
      },
      err => {
        if (err.code === err.PERMISSION_DENIED) {
          reject(new Error("Prístup k polohe bol zamietnutý. Povoľte GPS pre túto stránku."));
        } else if (err.code === err.TIMEOUT) {
          reject(new Error("Získavanie GPS polohy trvalo pridlho. Skúste to znova."));
        } else {
          reject(new Error("Nepodarilo sa získať GPS polohu."));
        }
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
    );
  });
}

function wmoLabel(code: number): string {
  if (code === 0) return "Jasno";
  if (code === 1) return "Prevažne jasno";
  if (code === 2) return "Polooblačno";
  if (code === 3) return "Zamračené";
  if (code === 45 || code === 48) return "Hmla";
  if (code >= 51 && code <= 57) return "Mrholenie";
  if (code === 66 || code === 67) return "Mrznúci dážď";
  if (code >= 61 && code <= 65) return "Dážď";
  if (code >= 71 && code <= 77) return "Sneženie";
  if (code >= 80 && code <= 82) return "Prehánky";
  if (code === 85 || code === 86) return "Snehové prehánky";
  if (code >= 95 && code <= 99) return "Búrka";
  return "Premenlivé počasie";
}

function bratislavaToday(): string {
  return new Intl.DateTimeFormat("en-CA", {
    timeZone: "Europe/Bratislava",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date());
}

export async function fetchWeather(lat: number, lon: number, date?: string): Promise<string> {
  const validDate = typeof date === "string" && /^\d{4}-\d{2}-\d{2}$/.test(date) ? date : "";
  const isPast = validDate !== "" && validDate < bratislavaToday();
  const qLat = lat.toFixed(4);
  const qLon = lon.toFixed(4);

  const url = isPast
    ? `https://archive-api.open-meteo.com/v1/archive?latitude=${qLat}&longitude=${qLon}&start_date=${validDate}&end_date=${validDate}&daily=weather_code,temperature_2m_min,temperature_2m_max,precipitation_sum,wind_speed_10m_max&timezone=Europe%2FBratislava`
    : `https://api.open-meteo.com/v1/forecast?latitude=${qLat}&longitude=${qLon}&current=temperature_2m,weather_code,wind_speed_10m&timezone=Europe%2FBratislava`;

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 10000);
  try {
    const res = await fetch(url, { signal: controller.signal });
    if (!res.ok) throw new Error("Služba počasia je momentálne nedostupná.");
    const data = await res.json();

    if (isPast) {
      const daily = data?.daily;
      if (!daily || !Array.isArray(daily.weather_code) || daily.weather_code.length === 0) {
        throw new Error("Pre zadaný dátum nie sú dostupné údaje o počasí.");
      }
      const code = Number(daily.weather_code[0]);
      const tMin = Math.round(Number(daily.temperature_2m_min?.[0]));
      const tMax = Math.round(Number(daily.temperature_2m_max?.[0]));
      const wind = Math.round(Number(daily.wind_speed_10m_max?.[0]));
      const precip = Number(daily.precipitation_sum?.[0] ?? 0);
      const parts = [wmoLabel(code)];
      if (Number.isFinite(tMin) && Number.isFinite(tMax)) parts.push(`${tMin} – ${tMax} °C`);
      if (Number.isFinite(wind)) parts.push(`vietor ${wind} km/h`);
      if (Number.isFinite(precip) && precip >= 0.1) parts.push(`zrážky ${precip.toFixed(1).replace(".", ",")} mm`);
      return parts.join(", ");
    }

    const current = data?.current;
    if (!current || current.temperature_2m === undefined) {
      throw new Error("Nepodarilo sa načítať aktuálne počasie.");
    }
    const code = Number(current.weather_code);
    const temp = Math.round(Number(current.temperature_2m));
    const wind = Math.round(Number(current.wind_speed_10m));
    const parts = [wmoLabel(code)];
    if (Number.isFinite(temp)) parts.push(`${temp} °C`);
    if (Number.isFinite(wind)) parts.push(`vietor ${wind} km/h`);
    return parts.join(", ");
  } catch (err) {
    if (err instanceof Error && err.name === "AbortError") {
      throw new Error("Načítanie počasia vypršalo. Skontrolujte pripojenie.");
    }
    throw err instanceof Error ? err : new Error("Nepodarilo sa načítať počasie.");
  } finally {
    clearTimeout(timer);
  }
}

function renameToJpg(name: string): string {
  const base = name.replace(/\.[^./\\]+$/, "");
  return `${base || "foto"}.jpg`;
}

export async function resizePhotoIfNeeded(file: File): Promise<File> {
  if (file.type === "image/gif" || file.size <= RESIZE_THRESHOLD_BYTES) {
    return file;
  }
  try {
    let source: CanvasImageSource;
    let width = 0;
    let height = 0;
    let cleanup: () => void = () => {};

    if (typeof createImageBitmap === "function") {
      const bitmap = await createImageBitmap(file);
      source = bitmap;
      width = bitmap.width;
      height = bitmap.height;
      cleanup = () => bitmap.close();
    } else {
      const url = URL.createObjectURL(file);
      const img = await new Promise<HTMLImageElement>((resolve, reject) => {
        const el = new Image();
        el.onload = () => resolve(el);
        el.onerror = () => reject(new Error("decode"));
        el.src = url;
      });
      source = img;
      width = img.naturalWidth;
      height = img.naturalHeight;
      cleanup = () => URL.revokeObjectURL(url);
    }

    try {
      const longest = Math.max(width, height);
      if (longest <= 0) return file;
      const scale = longest > MAX_PHOTO_EDGE ? MAX_PHOTO_EDGE / longest : 1;
      const targetW = Math.max(1, Math.round(width * scale));
      const targetH = Math.max(1, Math.round(height * scale));
      const canvas = document.createElement("canvas");
      canvas.width = targetW;
      canvas.height = targetH;
      const ctx = canvas.getContext("2d");
      if (!ctx) return file;
      ctx.drawImage(source, 0, 0, targetW, targetH);
      const blob = await new Promise<Blob | null>(resolve =>
        canvas.toBlob(resolve, "image/jpeg", 0.84)
      );
      if (!blob || blob.size >= file.size) return file;
      return new File([blob], renameToJpg(file.name), {
        type: "image/jpeg",
        lastModified: file.lastModified,
      });
    } finally {
      cleanup();
    }
  } catch {
    return file;
  }
}

export function loadDraft<T>(): T | null {
  try {
    const raw = localStorage.getItem(DRAFT_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === "object" ? (parsed as T) : null;
  } catch {
    return null;
  }
}

export function saveDraft(payload: unknown): void {
  try {
    localStorage.setItem(DRAFT_KEY, JSON.stringify(payload));
  } catch {
    // ignore quota / private browsing errors
  }
}

export function clearDraft(): void {
  try {
    localStorage.removeItem(DRAFT_KEY);
  } catch {
    // ignore storage errors
  }
}
