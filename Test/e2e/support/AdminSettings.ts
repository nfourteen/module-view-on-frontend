export function adminUser(): string {
    return required('MAGENTO_ADMIN_USER');
}

export function adminPassword(): string {
    return required('MAGENTO_ADMIN_PASSWORD');
}

export function adminFrontName(): string {
    return process.env.MAGENTO_ADMIN_FRONTNAME || 'admin';
}

function required(name: string): string {
    const value = process.env[name];
    if (!value) {
        throw new Error(`${name} is not set. Set it in the environment or in Test/e2e/.env.`);
    }

    return value;
}
