import Link from "next/link";
import { cookieBar, footer, serviceNav } from "@/content/common";
import { CookieSettingsButton } from "./CookieSettingsButton";
import { footerNav } from "@/content/02-mapa-webu";
import { typo } from "@/lib/typo";
import { Container } from "@/components/ui/Container";
import { FullLogo } from "@/components/ui/Logo";
import { Rich } from "@/components/ui/Rich";
import { site } from "@/lib/site";

export function Footer() {
  return (
    <footer id="site-footer" data-doc="9.2" className="on-dark bg-ink text-chalk">
      {/* na mobile rezerva pre spodnú lištu Zavolať/Napísať priamo v pätičke (tmavá), nie pod ňou */}
      <Container className="pt-20 pb-[calc(2.5rem+var(--mobile-bar-h)+env(safe-area-inset-bottom))] md:pt-24 md:pb-10">
        <div className="flex flex-col gap-10 border-b border-chalk/15 pb-12 lg:flex-row lg:items-center lg:justify-between">
          <Link href="/" className="self-start">
            <FullLogo tone="light" sizes="220px" className="w-[180px] md:w-[220px]" />
          </Link>
          <nav aria-label="Navigácia v pätičke">
            <ul className="flex flex-wrap gap-x-7 gap-y-3 text-[15px]">
              {footerNav.map((item) => (
                <li key={item.href}>
                  <Link href={item.href} className="text-chalk-muted transition-colors hover:text-chalk">
                    {item.label}
                  </Link>
                </li>
              ))}
            </ul>
          </nav>
        </div>

        <div className="grid gap-12 py-12 md:grid-cols-2 lg:grid-cols-12">
          <address data-doc="9.2" className="text-[15px] leading-[1.8] not-italic text-chalk-muted lg:col-span-4">
            <p className="mb-2 font-semibold text-chalk">{typo(footer.company)}</p>
            {footer.lines.map((line) => (
              <p key={line}>
                <Rich text={line} />
              </p>
            ))}
          </address>

          <nav aria-label="Právne informácie" className="lg:col-span-2">
            <ul className="space-y-2.5 text-[15px]">
              {footer.links.map((link) => (
                <li key={link.href}>
                  <Link href={link.href} className="text-chalk-muted transition-colors hover:text-chalk">
                    {link.label}
                  </Link>
                </li>
              ))}
              <li>
                <CookieSettingsButton
                  label={cookieBar.footerLink}
                  className="cursor-pointer text-left text-chalk-muted transition-colors hover:text-chalk"
                />
              </li>
            </ul>
          </nav>

          <nav aria-label="Služby" className="lg:col-span-3">
            <ul className="space-y-2.5 text-[15px]">
              {serviceNav.map((service) => (
                <li key={service.href}>
                  <Link href={service.href} className="text-chalk-muted transition-colors hover:text-chalk">
                    {service.label}{service.badge ? ` · ${service.badge}` : ""}
                  </Link>
                </li>
              ))}
            </ul>
          </nav>

          <div data-doc="9.2" className="text-[13px] leading-[1.7] text-chalk/60 md:col-span-2 lg:col-span-3">
            <p className="mb-2 font-semibold tracking-[0.14em] text-sand uppercase">{footer.noticeLabel}</p>
            <p>{typo(footer.notice)}</p>
          </div>
        </div>

        {/* md:pb-12 – na desktope riadok nad plávajúcou ikonou asistentky (na mobile sa pri pätičke skrýva) */}
        <div className="flex flex-col gap-2 border-t border-chalk/15 pt-8 text-[13px] text-chalk/60 md:flex-row md:items-baseline md:justify-between md:gap-6 md:pb-12">
          <p>{typo(footer.copyright(new Date().getFullYear()))}</p>
          <p>
            Web vytvoril{" "}
            <a
              href={site.creditUrl}
              target="_blank"
              rel="noopener"
              className="underline-offset-4 hover:underline hover:decoration-chalk/40"
            >
              {site.creditName}
            </a>
          </p>
        </div>
      </Container>
    </footer>
  );
}
