import { request, type APIRequestContext } from '@playwright/test';
import { adminPassword, adminUser } from './AdminSettings';

/**
 * Magento's REST API, signed in as the suite's admin.
 *
 * The suite reaches the store over HTTP only, so it runs the same from the host, from CI and from a
 * container that sees nothing but the store. An admin token is a JWT that Magento does not store, so
 * asking for one leaves nothing behind.
 */
export class MagentoRest {
    private constructor(private readonly api: APIRequestContext) {}

    static async signIn(baseURL: string): Promise<MagentoRest> {
        const anonymous = await request.newContext({ baseURL, ignoreHTTPSErrors: true });
        const response = await anonymous.post('rest/V1/integration/admin/token', {
            data: {
                username: adminUser(),
                password: adminPassword(),
            },
        });
        if (!response.ok()) {
            throw new Error(`The admin REST token was refused: ${response.status()} ${await response.text()}`);
        }
        const token = (await response.json()) as string;
        await anonymous.dispose();

        return new MagentoRest(await request.newContext({
            baseURL,
            ignoreHTTPSErrors: true,
            extraHTTPHeaders: { Authorization: `Bearer ${token}` },
        }));
    }

    async get<T>(path: string): Promise<T | null> {
        const response = await this.api.get(`rest/all/V1/${path}`);
        if (response.status() === 404) {
            return null;
        }

        return this.parse<T>('GET', path, response);
    }

    async post<T>(path: string, data: unknown): Promise<T> {
        return this.parse<T>('POST', path, await this.api.post(`rest/all/V1/${path}`, { data }));
    }

    /**
     * Like post(), but a route the install doesn't have, such as an MSI route without MSI, answers null.
     */
    async postIfRouteExists<T>(path: string, data: unknown): Promise<T | null> {
        const response = await this.api.post(`rest/all/V1/${path}`, { data });
        if (response.status() === 404) {
            return null;
        }

        return this.parse<T>('POST', path, response);
    }

    /**
     * Saves values for one store view, the way an admin does with the edit page's scope switcher.
     */
    async putInStoreView<T>(storeCode: string, path: string, data: unknown): Promise<T> {
        return this.parse<T>('PUT', path, await this.api.put(`rest/${storeCode}/V1/${path}`, { data }));
    }

    async delete(path: string): Promise<void> {
        const response = await this.api.delete(`rest/all/V1/${path}`);
        if (response.status() !== 404) {
            await this.parse('DELETE', path, response);
        }
    }

    async dispose(): Promise<void> {
        await this.api.dispose();
    }

    private async parse<T>(method: string, path: string, response: Awaited<ReturnType<APIRequestContext['get']>>): Promise<T> {
        if (!response.ok()) {
            throw new Error(`${method} ${path} failed: ${response.status()} ${await response.text()}`);
        }

        return (await response.json()) as T;
    }
}
