import * as React from "react"

import { cn } from "@/lib/utils"

/** The browser's own checkbox: no extra JavaScript, and it works everywhere. */
function Checkbox({
  className,
  ...props
}: Omit<React.ComponentProps<"input">, "type">) {
  return (
    <input
      type="checkbox"
      data-slot="checkbox"
      className={cn(
        "accent-primary size-4 pointer-coarse:size-5 shrink-0 cursor-[inherit] disabled:opacity-50",
        className
      )}
      {...props}
    />
  )
}

export { Checkbox }
