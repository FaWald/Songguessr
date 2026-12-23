import { test } from '@playwright/test';
import { firstSound, installAudioProbe } from './web-audio';

test('first sound can be measured with one answer field and no submit button', async ({ context }) => {
  await installAudioProbe(context);
  const page = await context.newPage();
  await page.setContent('<form aria-label="Dein Tipp"><input name="year" disabled></form>');
  const target = await page.evaluate(async () => {
    const audio = new AudioContext();
    await audio.resume();
    const source = audio.createBufferSource();
    source.buffer = audio.createBuffer(1, audio.sampleRate, audio.sampleRate);
    source.loop = true;
    source.connect(audio.destination);
    const when = audio.currentTime + 0.5;
    source.start(when);
    const enableAtStart = () => {
      if (audio.currentTime < when) requestAnimationFrame(enableAtStart);
      else document.querySelector('input')!.disabled = false;
    };
    requestAnimationFrame(enableAtStart);
    return performance.timeOrigin + performance.now() + 500;
  });
  await firstSound([{ page, clipIndex: 0 }], target);
});
