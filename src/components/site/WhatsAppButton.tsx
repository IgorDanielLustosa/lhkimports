import { MessageCircle } from "lucide-react";
import { messages, whatsappLink } from "@/lib/whatsapp";
import { site } from "@/config/site";

export function WhatsAppButton() {
  return (
    <a
      href={whatsappLink(messages.general)}
      target="_blank"
      rel="noopener noreferrer"
      aria-label={`Falar no WhatsApp ${site.whatsappDisplay}`}
      className="fixed right-4 bottom-4 z-50 inline-flex items-center gap-3 rounded-full bg-gradient-to-r from-gold-deep via-gold-soft to-gold px-4 py-4 text-primary-foreground shadow-[var(--shadow-gold)] transition-transform duration-300 hover:-translate-y-1 active:scale-95 sm:right-6 sm:bottom-6 sm:px-6"
    >
      <MessageCircle className="h-6 w-6" aria-hidden="true" />
      <span className="hidden text-sm font-semibold sm:inline">Fale conosco</span>
    </a>
  );
}
