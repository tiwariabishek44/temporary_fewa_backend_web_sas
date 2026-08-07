// resources/js/reader/page-sound.js
const STORAGE_KEY = 'reader:muted';
export function createPageSound(src = '/audio/page-turn.wav') {
  const audio = new Audio(src);
  audio.preload = 'auto';
  // localStorage can throw (private mode / quota / disabled cookies) — never let that
  // propagate out of createPageSound(), or it would block the whole reader from mounting.
  let muted = false;
  try { muted = localStorage.getItem(STORAGE_KEY) === '1'; } catch {}
  return {
    isMuted: () => muted,
    toggle() {
      muted = !muted;
      try { localStorage.setItem(STORAGE_KEY, muted ? '1' : '0'); } catch {}
      return muted;
    },
    play() { if (muted) return; audio.currentTime = 0; audio.play().catch(() => {}); },
  };
}
