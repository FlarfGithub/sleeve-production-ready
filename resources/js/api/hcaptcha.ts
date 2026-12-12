interface Captcha {
  render(element: HTMLElement, options: {
    sitekey: string; size: 'compact' | 'normal'; callback: (token: string) => void;
    'expired-callback': () => void; 'error-callback': () => void;
  }): string;
  remove(id: string): void;
}

declare global {
  interface Window { hcaptcha?: Captcha; sleeveCaptchaReady?: () => void }
}
let pending: Promise<Captcha> | undefined;
export function loadCaptcha() {
  if (pending) return pending;
  pending = new Promise<Captcha>((resolve, reject) => {
    const script = document.createElement('script');
    const fail = () => {
      clearTimeout(timer);
      script.remove();
      delete window.sleeveCaptchaReady;
      pending = undefined;
      reject(new Error('hCaptcha nu s-a încărcat. Verifică conexiunea.'));
    };
    const timer = window.setTimeout(fail, 15000);
    window.sleeveCaptchaReady = () => {
      if (!window.hcaptcha) return fail();
      clearTimeout(timer);
      resolve(window.hcaptcha);
    };
    script.onerror = fail;
    script.src = 'https://js.hcaptcha.com/1/api.js?render=explicit&onload=sleeveCaptchaReady';
    document.head.append(script);
  });
  return pending;
}
