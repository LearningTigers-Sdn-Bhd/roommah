import { SelectBox } from '@/components/app/select-box';
import { useState } from 'react';
export function TokenExpiry() {
    const [value, setValue] = useState('');
    return (
        <div className="grid gap-1.5 text-sm">
            <label className="grid gap-2">
                Token lifetime
                <SelectBox
                    name="expiry"
                    required
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    className="h-9 w-full rounded-md border border-input bg-background px-3 shadow-xs focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <option value="" disabled>
                        Choose how long the token works
                    </option>
                    {[7, 30, 90, 180].map((days) => (
                        <option key={days} value={days}>
                            {days} days
                        </option>
                    ))}
                    <option value="year">1 year</option>
                    <option value="never">Never expires</option>
                </SelectBox>
            </label>
            {value === 'never' && (
                <p role="status" className="text-sm text-muted-foreground">
                    This token stays valid until you revoke or replace it.
                    Anyone with a copy can use it during that time.
                </p>
            )}
        </div>
    );
}
