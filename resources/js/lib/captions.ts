export type TimedWord = { text: string; startMs: number; endMs: number };
export type CaptionCue = TimedWord;

const cleanLine = (text: string) => text.trim().replace(/\s+/gu, ' ');

export function groupCaptionWords(words: TimedWord[]): CaptionCue[] {
  const cues: CaptionCue[] = [];
  let wordCount = 0;
  for (const word of [...words].sort((a, b) => a.startMs - b.startMs)) {
    const text = cleanLine(word.text);
    if (!text || word.endMs <= word.startMs) continue;

    const current = cues.at(-1);
    const joined = current ? current.text + (/^[,.!?;:…]/u.test(text) ? '' : ' ') + text : text;
    if (current && (word.startMs < current.endMs
      || (wordCount < 6 && joined.length <= 42 && word.endMs - current.startMs <= 2700 && word.startMs - current.endMs <= 450))) {
      current.text = joined;
      current.endMs = Math.max(current.endMs, word.endMs);
      wordCount++;
    } else {
      cues.push({ ...word, text });
      wordCount = 1;
    }
  }
  return cues;
}

export function srtTimestamp(milliseconds: number): string {
  const seconds = Math.floor(milliseconds / 1000);
  const parts = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60];
  return parts.map(part => String(part).padStart(2, '0')).join(':')
    + ',' + String(milliseconds % 1000).padStart(3, '0');
}

export function captionsToSrt(captions: CaptionCue[]): string {
  return captions.map(cue => ({ ...cue, text: cleanLine(cue.text) })).filter(cue => cue.text)
    .map((cue, index) => `${index + 1}\n${srtTimestamp(cue.startMs)} --> ${srtTimestamp(cue.endMs)}\n${cue.text}\n`)
    .join('\n');
}
