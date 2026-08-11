import logoAsset from "@/assets/lhk-logo.jpg";
import { site } from "@/config/site";
import { cn } from "@/lib/utils";

export function Logo({ className }: { className?: string }) {
  return (
    <span className={cn("flex items-center gap-3", className)}>
      <img
        src={logoAsset}
        alt={`${site.name} — logotipo`}
        width={44}
        height={44}
        className="h-11 w-11 rounded-full object-cover ring-1 ring-gold/40"
      />
      <span className="flex flex-col leading-none">
        <span className="font-display text-lg tracking-[0.18em] text-foreground">
          LHK
        </span>
        <span className="text-[0.6rem] tracking-[0.42em] text-gold/80 uppercase">
          Imports
        </span>
      </span>
    </span>
  );
}
