import { useEffect, useRef, useState, type ReactNode } from "react";
import { cn } from "@/lib/utils";

type RevealProps = {
  children: ReactNode;
  className?: string | undefined;
  delay?: number | undefined;
  /** Variação do movimento inicial. */
  variant?: "up" | "scale" | "mask" | undefined;
  as?: "div" | "li" | "section" | "article" | "span";
};

/**
 * Revela o conteúdo ao entrar na viewport usando apenas transform/opacity.
 * Respeita prefers-reduced-motion (o conteúdo aparece sem animação).
 */
export function Reveal({
  children,
  className,
  delay = 0,
  variant = "up",
  as: Tag = "div",
}: RevealProps) {
  const ref = useRef<HTMLElement | null>(null);
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    const node = ref.current;
    if (!node) return;

    const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reduced) {
      setVisible(true);
      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        for (const entry of entries) {
          if (entry.isIntersecting) {
            setVisible(true);
            observer.unobserve(entry.target);
          }
        }
      },
      { rootMargin: "0px 0px -10% 0px", threshold: 0.1 },
    );

    observer.observe(node);
    return () => observer.disconnect();
  }, []);

  const hidden =
    variant === "scale"
      ? "opacity-0 scale-[0.97]"
      : variant === "mask"
        ? // Recorte parcial: com 100% o observador nunca detecta o elemento e ele não aparece.
          "opacity-0 translate-y-6 [clip-path:inset(0_0_70%_0)]"
        : "opacity-0 translate-y-6";

  return (
    <Tag
      ref={ref as never}
      style={{ transitionDelay: `${delay}ms` }}
      className={cn(
        "transition-[opacity,transform,clip-path] duration-700 ease-out motion-reduce:transition-none",
        visible ? "opacity-100 translate-y-0 scale-100 [clip-path:inset(0_0_0_0)]" : hidden,
        className,
      )}
    >
      {children}
    </Tag>
  );
}
