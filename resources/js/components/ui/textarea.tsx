import * as React from "react"

import { cn } from "@/lib/utils"

function Textarea({ className, ...props }: React.ComponentProps<"textarea">) {
  return (
    <textarea
      data-slot="textarea"
      className={cn(
        "border-input placeholder:text-muted-foreground min-h-20 w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base disabled:opacity-50 md:text-sm aria-invalid:border-destructive",
        className
      )}
      {...props}
    />
  )
}

export { Textarea }
