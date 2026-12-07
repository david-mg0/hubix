import { type ComponentProps } from "react";
import { cn } from "cn";
import { ScrollArea as ScrollAreaPrimitive } from "radix-ui";
import "./barra-scroll.css";

export function BarraScroll({
  className,
  children,
  ...props
}: ComponentProps<typeof ScrollAreaPrimitive.Root>) {
  return (
    <ScrollAreaPrimitive.Root
      type="hover"
      scrollHideDelay={500}
      className={cn("barra-scroll", className)}
      {...props}
    >
      <ScrollAreaPrimitive.Viewport className="barra-scroll-vista">{children}</ScrollAreaPrimitive.Viewport>
      <ScrollAreaPrimitive.ScrollAreaScrollbar orientation="vertical" className="barra-scroll-eje barra-scroll-eje-y">
        <ScrollAreaPrimitive.ScrollAreaThumb className="barra-scroll-pulgar" />
      </ScrollAreaPrimitive.ScrollAreaScrollbar>
      <ScrollAreaPrimitive.ScrollAreaScrollbar orientation="horizontal" className="barra-scroll-eje barra-scroll-eje-x">
        <ScrollAreaPrimitive.ScrollAreaThumb className="barra-scroll-pulgar" />
      </ScrollAreaPrimitive.ScrollAreaScrollbar>
      <ScrollAreaPrimitive.Corner className="barra-scroll-esquina" />
    </ScrollAreaPrimitive.Root>
  );
}
