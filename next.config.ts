import type { NextConfig } from "next";

/**
 * Statický export (`out/`) pre bežný Apache hosting bez Node.js.
 *
 * Hlavičky (CSP a ďalšie) a 301 presmerovania sa pri `output: "export"` neuplatnia –
 * na produkcii ich zabezpečuje public/.htaccess. Tu zostávajú iba pre `next dev`,
 * aby sa vývoj správal rovnako ako ostrý web.
 */
const isDev = process.env.NODE_ENV === "development";

/**
 * Content-Security-Policy bez nonce (stránky sú statické). Rovnaké znenie je v public/.htaccess.
 * Výnimky z 'self': Cloudflare Turnstile (skript + iframe pri kontaktnom formulári)
 * a Google Maps (iframe s mapou na /kontakt). 'unsafe-eval' iba pre `next dev` (React Refresh).
 */
const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com${isDev ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data:",
  "font-src 'self'",
  "connect-src 'self'",
  "frame-src https://challenges.cloudflare.com https://www.google.com",
  "frame-ancestors 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "object-src 'none'",
].join("; ");

const securityHeaders = [
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
  { key: "Content-Security-Policy", value: csp },
];

const nextConfig: NextConfig = {
  output: "export",
  trailingSlash: true,
  images: {
    unoptimized: true,
  },
  ...(isDev && {
    headers: async () => [{ source: "/(.*)", headers: securityHeaders }],
    redirects: async () => [
      // stránka Náš tím bola zrušená na želanie klienta
      { source: "/nas-tim", destination: "/o-mne", statusCode: 301 },
      { source: "/dopravne-nehody", destination: "/sluzby/dopravne-nehody", permanent: true },
      { source: "/trestne-pravo", destination: "/sluzby/trestne-pravo", permanent: true },
      { source: "/obchodne-pravo", destination: "/sluzby/obchodne-pravo", permanent: true },
    ],
  }),
};

export default nextConfig;
