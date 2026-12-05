const STORAGE_KEY = 'tapzy.merchant.sound_enabled';
const AUDIO_BASE_PATH = '/audio/id';
const SPEECH_TIMEOUT_MS = 12000;
const DYNAMIC_TTS_TIMEOUT_MS = 6500;

const DIGIT_WORDS = {
    '0': 'nol',
    '1': 'satu',
    '2': 'dua',
    '3': 'tiga',
    '4': 'empat',
    '5': 'lima',
    '6': 'enam',
    '7': 'tujuh',
    '8': 'delapan',
    '9': 'sembilan',
};

let audioContext = null;
let announceGeneration = 0;
let announcing = false;
let safetyTimer = null;
let activeAudioSource = null;
let activeAudioElement = null;
let activeUtterance = null;
let activeFetchController = null;

const clipBufferCache = new Map();
const dynamicBufferCache = new Map();
const stateListeners = new Set();

function notifyState() {
    for (const listener of stateListeners) {
        try {
            listener(announcing);
        } catch {
        }
    }
}

function clearSafetyTimer() {
    if (safetyTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(safetyTimer);
        safetyTimer = null;
    }
}

function setAnnouncing(next) {
    clearSafetyTimer();
    const normalized = Boolean(next);
    if (announcing === normalized) return;

    announcing = normalized;
    if (announcing && typeof window !== 'undefined') {
        safetyTimer = window.setTimeout(() => {
            announcing = false;
            safetyTimer = null;
            notifyState();
        }, SPEECH_TIMEOUT_MS);
    }

    notifyState();
}

export function isAnnouncing() {
    return announcing;
}

export function subscribeAnnouncerState(listener) {
    if (typeof listener !== 'function') return () => {};
    stateListeners.add(listener);
    listener(announcing);
    return () => stateListeners.delete(listener);
}

export function formatSpokenQueueNumber(formattedNumber) {
    const raw = String(formattedNumber ?? '').trim();
    if (!raw) return '';

    const parts = raw.split('-').map((part) => part.trim()).filter(Boolean);

    return parts
        .map((part) => {
            if (/^\d+$/.test(part)) {
                return [...part].map((char) => DIGIT_WORDS[char] ?? char).join(' ');
            }

            return [...part]
                .map((char) => (DIGIT_WORDS[char] ?? char))
                .join(' ')
                .replace(/\s+/g, ' ');
        })
        .join(', ');
}

export function buildAnnouncementText(queue) {
    const formattedNumber = typeof queue === 'string' ? queue : queue?.formatted_number;
    const spokenNumber = formatSpokenQueueNumber(formattedNumber);
    if (!spokenNumber) return '';

    const customerName = typeof queue === 'object' && queue !== null
        ? String(queue.customer_name ?? '').trim()
        : '';

    if (customerName) {
        return `Nomor antrean ${spokenNumber}, atas nama ${customerName}.`;
    }

    return `Nomor antrean ${spokenNumber}.`;
}

export function buildAudioClipKeys(queue) {
    const formattedNumber = typeof queue === 'string' ? queue : queue?.formatted_number;
    const tokens = String(formattedNumber ?? '')
        .toLowerCase()
        .replace(/[^a-z0-9]/g, '');

    if (!tokens) return [];

    return ['nomor-antrean', ...tokens];
}

export function isIndonesianVoice(voice) {
    if (!voice) return false;
    const lang = String(voice.lang ?? '').trim().toLowerCase().replace('_', '-');
    const name = String(voice.name ?? '').trim().toLowerCase();

    if (/\bespeak\b/.test(name)) return false;

    return lang === 'id-id'
        || lang === 'id'
        || lang.startsWith('id-')
        || /\bindonesia\b/.test(name);
}

export function selectIndonesianVoice(voices = []) {
    const indonesianVoices = voices.filter(isIndonesianVoice);
    if (!indonesianVoices.length) return null;

    return indonesianVoices.find((voice) => /google|microsoft|gadis|ardi|natural|damayanti/i.test(String(voice.name ?? '')) && /^id[-_]id$/i.test(String(voice.lang ?? '')))
        ?? indonesianVoices.find((voice) => /^id[-_]id$/i.test(String(voice.lang ?? '')))
        ?? indonesianVoices[0];
}

export function isSoundEnabled() {
    try {
        if (typeof window === 'undefined' || !window.localStorage) return true;
        return window.localStorage.getItem(STORAGE_KEY) !== 'false';
    } catch {
        return true;
    }
}

export function setSoundEnabled(enabled) {
    try {
        if (typeof window === 'undefined' || !window.localStorage) return Boolean(enabled);
        window.localStorage.setItem(STORAGE_KEY, enabled ? 'true' : 'false');
    } catch {
        return Boolean(enabled);
    }

    return Boolean(enabled);
}

export function isSpeechSupported() {
    return typeof window !== 'undefined'
        && 'speechSynthesis' in window
        && typeof window.SpeechSynthesisUtterance === 'function';
}

export function isAudioSupported() {
    if (typeof window === 'undefined') return false;
    return Boolean(window.AudioContext || window.webkitAudioContext || typeof window.Audio === 'function' || isSpeechSupported());
}

function getAudioContext() {
    if (typeof window === 'undefined') return null;
    const Context = window.AudioContext || window.webkitAudioContext;
    if (!Context) return null;

    if (!audioContext || audioContext.state === 'closed') {
        audioContext = new Context();
    }

    return audioContext;
}

export function unlockAudio() {
    try {
        const ctx = getAudioContext();
        if (ctx && ctx.state === 'suspended') {
            ctx.resume().catch(() => {});
        }
        if (isSpeechSupported()) {
            window.speechSynthesis.getVoices();
        }
    } catch {
    }
}

function playBellTone(ctx, frequency, startOffset, duration) {
    const startTime = ctx.currentTime + startOffset;
    const oscillator = ctx.createOscillator();
    const gain = ctx.createGain();

    oscillator.type = 'sine';
    oscillator.frequency.setValueAtTime(frequency, startTime);

    gain.gain.setValueAtTime(0.0001, startTime);
    gain.gain.exponentialRampToValueAtTime(0.18, startTime + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration);

    oscillator.connect(gain);
    gain.connect(ctx.destination);

    oscillator.start(startTime);
    oscillator.stop(startTime + duration + 0.02);
}

export async function playChime() {
    try {
        const ctx = getAudioContext();
        if (!ctx) return;

        if (ctx.state === 'suspended') {
            await ctx.resume();
        }

        playBellTone(ctx, 880, 0, 0.22);
        playBellTone(ctx, 1174.66, 0.18, 0.32);

        await new Promise((resolve) => window.setTimeout(resolve, 420));
    } catch {
    }
}

async function resolveIndonesianVoice(synth) {
    const initialVoices = synth.getVoices?.() ?? [];
    const initial = selectIndonesianVoice(initialVoices);
    if (initial || initialVoices.length > 0) return initial;

    return new Promise((resolve) => {
        let settled = false;
        const finish = (voice) => {
            if (settled) return;
            settled = true;
            if (typeof synth.removeEventListener === 'function') {
                synth.removeEventListener('voiceschanged', onVoicesChanged);
            }
            window.clearTimeout(timer);
            resolve(voice);
        };

        const onVoicesChanged = () => {
            const found = selectIndonesianVoice(synth.getVoices?.() ?? []);
            if (found) finish(found);
        };

        if (typeof synth.addEventListener === 'function') {
            synth.addEventListener('voiceschanged', onVoicesChanged);
        }

        const timer = window.setTimeout(() => {
            finish(selectIndonesianVoice(synth.getVoices?.() ?? []));
        }, 350);
    });
}

function trimBufferSilence(ctx, buffer) {
    const channels = buffer.numberOfChannels;
    const length = buffer.length;
    const sampleRate = buffer.sampleRate;
    const threshold = 0.012;
    const padSamples = Math.floor(sampleRate * 0.035);

    let start = length;
    let end = 0;

    for (let ch = 0; ch < channels; ch += 1) {
        const data = buffer.getChannelData(ch);
        for (let i = 0; i < length; i += 1) {
            if (Math.abs(data[i]) > threshold) {
                if (i < start) start = i;
                break;
            }
        }
        for (let i = length - 1; i >= 0; i -= 1) {
            if (Math.abs(data[i]) > threshold) {
                if (i > end) end = i;
                break;
            }
        }
    }

    if (start >= end) return buffer;

    const trimmedStart = Math.max(0, start - padSamples);
    const trimmedEnd = Math.min(length, end + padSamples);
    const trimmedLength = trimmedEnd - trimmedStart;
    if (trimmedLength <= 0) return buffer;

    const trimmed = ctx.createBuffer(channels, trimmedLength, sampleRate);
    for (let ch = 0; ch < channels; ch += 1) {
        trimmed.copyToChannel(buffer.getChannelData(ch).subarray(trimmedStart, trimmedEnd), ch);
    }

    return trimmed;
}

async function loadClipBuffer(ctx, key) {
    if (clipBufferCache.has(key)) {
        return clipBufferCache.get(key);
    }

    const response = await window.fetch(`${AUDIO_BASE_PATH}/${encodeURIComponent(key)}.mp3`);
    if (!response.ok) {
        throw new Error(`Audio clip ${key} unavailable`);
    }

    const arrayBuffer = await response.arrayBuffer();
    const decoded = await ctx.decodeAudioData(arrayBuffer);
    const trimmed = trimBufferSilence(ctx, decoded);
    clipBufferCache.set(key, trimmed);

    return trimmed;
}

function playDecodedClip(ctx, buffer, generation) {
    return new Promise((resolve) => {
        if (generation !== announceGeneration) {
            resolve();
            return;
        }

        const source = ctx.createBufferSource();
        source.buffer = buffer;
        source.connect(ctx.destination);
        activeAudioSource = source;

        source.onended = () => {
            if (activeAudioSource === source) activeAudioSource = null;
            resolve();
        };

        try {
            source.start(0);
        } catch {
            if (activeAudioSource === source) activeAudioSource = null;
            resolve();
        }
    });
}

function playElementSource(src, generation, revokeObjectUrl = false) {
    return new Promise((resolve) => {
        if (generation !== announceGeneration || typeof window.Audio !== 'function') {
            if (revokeObjectUrl) window.URL?.revokeObjectURL?.(src);
            resolve(false);
            return;
        }

        const audio = new window.Audio(src);
        activeAudioElement = audio;

        const done = (ok = true) => {
            if (activeAudioElement === audio) activeAudioElement = null;
            audio.onended = null;
            audio.onerror = null;
            if (revokeObjectUrl) window.URL?.revokeObjectURL?.(src);
            resolve(ok);
        };

        audio.onended = () => done(true);
        audio.onerror = () => done(false);
        audio.play().catch(() => done(false));
    });
}

async function fetchDynamicAudioBytes(queue, generation) {
    const queueId = queue?.id;
    const customerName = String(queue?.customer_name ?? '').trim();
    if (!queueId || !customerName || typeof window === 'undefined' || typeof window.fetch !== 'function') {
        return null;
    }

    const cacheKey = `${queueId}|${queue.formatted_number ?? ''}|${customerName}`;
    if (dynamicBufferCache.has(cacheKey)) {
        return { cacheKey, buffer: dynamicBufferCache.get(cacheKey), bytes: null };
    }

    const controller = typeof AbortController === 'function' ? new AbortController() : null;
    activeFetchController = controller;
    const timer = controller
        ? window.setTimeout(() => controller.abort(), DYNAMIC_TTS_TIMEOUT_MS)
        : null;

    try {
        const response = await window.fetch(`/api/v1/merchant/queues/${encodeURIComponent(queueId)}/announcement-audio`, {
            credentials: 'same-origin',
            headers: { Accept: 'audio/mpeg' },
            signal: controller?.signal,
        });

        if (!response.ok || generation !== announceGeneration) {
            return null;
        }

        const bytes = await response.arrayBuffer();
        if (!bytes.byteLength || generation !== announceGeneration) {
            return null;
        }

        return { cacheKey, buffer: null, bytes };
    } catch {
        return null;
    } finally {
        if (timer !== null) window.clearTimeout(timer);
        if (activeFetchController === controller) activeFetchController = null;
    }
}

async function playDynamicAudioPayload(payload, generation) {
    if (!payload || generation !== announceGeneration) return false;

    const ctx = getAudioContext();
    if (ctx) {
        try {
            if (ctx.state === 'suspended') {
                await ctx.resume();
            }

            let buffer = payload.buffer;
            if (!buffer && payload.bytes) {
                buffer = await ctx.decodeAudioData(payload.bytes.slice(0));
                if (dynamicBufferCache.size >= 50) {
                    const firstKey = dynamicBufferCache.keys().next().value;
                    if (firstKey !== undefined) dynamicBufferCache.delete(firstKey);
                }
                dynamicBufferCache.set(payload.cacheKey, buffer);
            }

            if (buffer) {
                await playDecodedClip(ctx, buffer, generation);
                return true;
            }
        } catch {
        }
    }

    if (payload.bytes && typeof window.Blob === 'function' && window.URL?.createObjectURL) {
        const url = window.URL.createObjectURL(new window.Blob([payload.bytes], { type: 'audio/mpeg' }));
        return playElementSource(url, generation, true);
    }

    return false;
}

async function playLocalClips(clipKeys, generation) {
    if (!clipKeys.length) return false;

    const ctx = getAudioContext();
    if (ctx) {
        try {
            if (ctx.state === 'suspended') {
                await ctx.resume();
            }

            const buffers = await Promise.all(clipKeys.map((key) => loadClipBuffer(ctx, key)));
            for (const buffer of buffers) {
                if (generation !== announceGeneration) return false;
                await playDecodedClip(ctx, buffer, generation);
            }
            return true;
        } catch {
        }
    }

    for (const key of clipKeys) {
        if (generation !== announceGeneration) return false;
        await playElementSource(`${AUDIO_BASE_PATH}/${encodeURIComponent(key)}.mp3`, generation);
    }

    return true;
}

function speakWithVoice(synth, voice, text, generation) {
    return new Promise((resolve) => {
        if (generation !== announceGeneration) {
            resolve(false);
            return;
        }

        try {
            const utterance = new window.SpeechSynthesisUtterance(text);
            activeUtterance = utterance;
            utterance.voice = voice;
            utterance.lang = voice.lang || 'id-ID';
            utterance.rate = 0.95;
            utterance.pitch = 1;
            utterance.volume = 1;

            const done = (ok) => {
                if (activeUtterance === utterance) activeUtterance = null;
                utterance.onend = null;
                utterance.onerror = null;
                resolve(ok);
            };

            utterance.onend = () => done(true);
            utterance.onerror = () => done(false);

            synth.speak(utterance);
        } catch {
            activeUtterance = null;
            resolve(false);
        }
    });
}

function cancelActivePlayback() {
    if (activeFetchController) {
        try {
            activeFetchController.abort();
        } catch {
        }
        activeFetchController = null;
    }

    if (activeAudioSource) {
        try {
            activeAudioSource.onended = null;
            activeAudioSource.stop();
        } catch {
        }
        activeAudioSource = null;
    }

    if (activeAudioElement) {
        try {
            activeAudioElement.onended = null;
            activeAudioElement.onerror = null;
            activeAudioElement.pause();
            activeAudioElement.currentTime = 0;
        } catch {
        }
        activeAudioElement = null;
    }

    if (isSpeechSupported()) {
        try {
            window.speechSynthesis.cancel();
        } catch {
        }
    }

    activeUtterance = null;
}

async function performAnnouncement({ queue = null, text, clipKeys, preferDynamic = false, preferSpeech = true, generation }) {
    setAnnouncing(true);

    try {
        const dynamicPromise = preferDynamic ? fetchDynamicAudioBytes(queue, generation) : Promise.resolve(null);
        await playChime();
        if (generation !== announceGeneration) return false;

        if (preferDynamic) {
            const dynamicPayload = await dynamicPromise;
            if (generation !== announceGeneration) return false;

            const playedDynamic = await playDynamicAudioPayload(dynamicPayload, generation);
            if (playedDynamic || generation !== announceGeneration) {
                return playedDynamic;
            }
        }

        if (preferSpeech && text && isSpeechSupported()) {
            const synth = window.speechSynthesis;
            const voice = await resolveIndonesianVoice(synth);
            if (generation !== announceGeneration) return false;

            if (voice) {
                const spoken = await speakWithVoice(synth, voice, text, generation);
                if (spoken || generation !== announceGeneration) {
                    return spoken;
                }
            }
        }

        return await playLocalClips(clipKeys, generation);
    } finally {
        if (generation === announceGeneration) {
            setAnnouncing(false);
        }
    }
}

export async function announceQueue(queue, { force = false, waitIfBusy = false } = {}) {
    if (!force && !isSoundEnabled()) return false;
    if (waitIfBusy && announcing) return false;

    const text = buildAnnouncementText(queue);
    const clipKeys = buildAudioClipKeys(queue);
    if (!text && !clipKeys.length) return false;

    const hasCustomerName = typeof queue === 'object' && queue !== null && Boolean(String(queue.customer_name ?? '').trim());
    const generation = ++announceGeneration;
    cancelActivePlayback();

    return performAnnouncement({
        queue,
        text,
        clipKeys,
        preferDynamic: hasCustomerName && Boolean(queue?.id),
        preferSpeech: hasCustomerName,
        generation,
    });
}

export async function testSpeaker() {
    if (announcing) return false;

    unlockAudio();
    const generation = ++announceGeneration;
    cancelActivePlayback();

    return performAnnouncement({
        text: 'Tes suara speaker berhasil. Panggilan antrean siap digunakan.',
        clipKeys: ['tes-speaker'],
        preferDynamic: false,
        preferSpeech: false,
        generation,
    });
}

export function stopAnnouncement() {
    announceGeneration += 1;
    cancelActivePlayback();
    setAnnouncing(false);
}
