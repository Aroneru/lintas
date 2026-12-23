import * as React from "react"

import { cn } from "@/lib/utils"

/** The browser's own select, which phones show as their familiar picker. */
function Select({ className, ...props }: React.ComponentProps<"select">) {
  return (
    <select
      data-slot="select"
      className={cn(
        "border-input bg-background h-9 pointer-coarse:h-11 w-full min-w-0 rounded-md border px-2 text-base disabled:opacity-50 md:text-sm aria-invalid:border-destructive",
        className
      )}
      {...props}
    />
  )
}

export { Select }
