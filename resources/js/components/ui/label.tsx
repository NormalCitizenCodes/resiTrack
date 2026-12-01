import * as LabelPrimitive from "@radix-ui/react-label"
import * as React from "react"

import { nearbyControl } from "@/lib/form-control"
import { cn } from "@/lib/utils"

/** Without an htmlFor, a label names the control written next to it, so no field goes unnamed. */
function Label({
  className,
  ...props
}: React.ComponentProps<typeof LabelPrimitive.Root>) {
  const label = React.useRef<HTMLLabelElement>(null)
  const generated = React.useId()
  const { htmlFor } = props

  React.useEffect(() => {
    const element = label.current

    if (!element || htmlFor || element.control) {
      return
    }

    const control = nearbyControl(element, "after")

    if (!control || control.getAttribute("aria-label")) {
      return
    }

    if (!control.id) {
      control.id = generated
    }

    element.htmlFor = control.id
  })

  return (
    <LabelPrimitive.Root
      ref={label}
      data-slot="label"
      className={cn(
        "text-sm leading-none font-medium select-none group-data-[disabled=true]:pointer-events-none group-data-[disabled=true]:opacity-50 peer-disabled:cursor-not-allowed peer-disabled:opacity-50",
        className
      )}
      {...props}
    />
  )
}

export { Label }
