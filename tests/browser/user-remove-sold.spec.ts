import { expect, test } from '@playwright/test';
import { aic } from './support/console';
import { insertCustomer, testCustomer } from './support/customers';
import { checkDigitHolds, literal, sql } from './support/inventory';
import { insertSale } from './support/sales';
import { DOMAIN, insertMember, removeSettingsLooks, signInMember } from './support/settings';
import { insertVehicle, testVehicle } from './support/vehicles';

// The look's own vehicle, `0LTPWURM{check digit}SR999401`, and its own buyer, so no other look shares either.
const STEM = '0LTPWURM';
const SERIAL = 'SR999401';
const VIN = `${STEM}${[...'0123456789X'].find((digit) => checkDigitHolds(`${STEM}${digit}${SERIAL}`)) ?? ''}${SERIAL}`;
const BUYER = 'pw.remove-sold@example.test';

// What a run of the console gave: its exit code and everything it printed.
interface Ran {
    status: number;
    output: string;
}

// Runs `bin/aic user:remove` on the login, keeping the exit code a refusal ends with.
function userRemove(login: string): Ran {
    try {
        return { status: 0, output: aic(['user:remove', login]) };
    } catch (error) {
        const failed = error as { status: number | null; stdout?: string; stderr?: string };

        return { status: failed.status ?? -1, output: `${failed.stdout ?? ''}${failed.stderr ?? ''}` };
    }
}

// Deletes the look's sale first, since its foreign keys hold the rows it names, then its vehicle, its buyer and its
// staff.
async function removeLook(): Promise<void> {
    sql(`DELETE FROM sales WHERE vehicle_id IN (SELECT id FROM vehicles WHERE vin = ${literal(VIN)})`);
    sql(`DELETE FROM vehicles WHERE vin = ${literal(VIN)}`);
    sql(`DELETE FROM customers WHERE email = ${literal(BUYER)}`);
    sql(`DELETE FROM sales WHERE salesperson_id IN (SELECT id FROM users WHERE email LIKE '%${DOMAIN}')`);
    await removeSettingsLooks();
}

test.beforeEach(async () => removeLook());
test.afterEach(async () => removeLook());

test('user:remove keeps a member a sale names, exits 1 and says to deactivate them in the settings', async ({ page }) => {
    expect(checkDigitHolds(VIN)).toBe(true);
    const admin = insertMember('Ada Remove', 'admin');
    const seller = insertMember('Sol Remove', 'salesperson');
    insertVehicle(testVehicle(VIN));
    insertCustomer(testCustomer('Probe Remove Buyer', BUYER));
    insertSale(VIN, { customer: BUYER, salesperson: seller.email, price: 17500, soldOn: '2026-11-02' });

    // The sale names the seller, so the command keeps them and says what to do instead.
    const ran = userRemove(seller.email);
    expect(ran.status).toBe(1);
    expect(ran.output).toContain(`user:remove kept ${seller.email}: records name them; deactivate them in the settings instead.`);
    expect(sql(`SELECT count(*) FROM users WHERE email = ${literal(seller.email)}`)).toEqual(['1']);

    // The settings still list them, where the admin can deactivate them.
    await signInMember(page, admin);
    await page.goto('/app/settings');
    await expect(page.locator('#members-table tr', { hasText: seller.email })).toHaveCount(1);
    await page.goto(`/app/settings/staff/${seller.id}`);
    await expect(page.locator('#member-active')).toHaveText('Deactivate');

    // A member no record names goes.
    const gone = userRemove(admin.email);
    expect(gone.status).toBe(0);
    expect(gone.output).toContain(`user ${admin.email} removed`);
});
