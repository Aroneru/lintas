import * as React from "react"

import { cn } from "@/lib/utils"

/** The browser's own radio button. Arrow keys go from one to the next. */
function Radio({
  className,
  ...props
}: Omit<React.ComponentProps<"input">, "type">) {
  return (
    <input
      type="radio"
      data-slot="radio"
      className={cn(
        "accent-primary size-4 pointer-coarse:size-5 shrink-0 cursor-[inherit] disabled:opacity-50",
        className
      )}
      {...props}
    />
  )
}

export { Radio }
