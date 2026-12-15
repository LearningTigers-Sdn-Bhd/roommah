import * as React from "react"
import { cn } from "@/lib/utils"
const Group = React.createContext<Pick<React.ComponentProps<"input">, "name" | "required" | "disabled"> & {value?: string; onValueChange?: (value:string) => void}>({})
function RadioGroup({name, value, defaultValue, onValueChange, required, disabled, className, ...props}: Omit<React.ComponentProps<"div">,"defaultValue"> & React.ContextType<typeof Group> & {defaultValue?: string}) {
 const id = React.useId()
 const [local, setLocal] = React.useState(defaultValue)
 return <Group.Provider value={{ name:name ?? id, value:value ?? local, required, disabled, onValueChange(next){setLocal(next);onValueChange?.(next)} }}><div role="radiogroup" data-slot="radio-group" className={cn("grid gap-3",className)} {...props}/></Group.Provider>
}
function RadioGroupItem({
  className,
  ...props
}: React.ComponentProps<"input"> & {value: string}) {
 const group = React.useContext(Group)
 return (<input type="radio" name={group.name} required={group.required} disabled={group.disabled} checked={group.value === props.value} onChange={() => group.onValueChange?.(props.value)} data-slot="radio-group-item"
      className={cn(
        "accent-primary aspect-square size-4 shrink-0 rounded-full border border-input text-primary shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:ring-destructive/40",
        className
      )}
      {...props}
    />
  )
}

export { RadioGroup, RadioGroupItem }
