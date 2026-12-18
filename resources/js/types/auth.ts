export type User = {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
};

/** What the current user may do, decided on the server in app/Enums/Role.php. */
export type Can = {
    editShapes: boolean;
    manageRooms: boolean;
    manageUsers: boolean;
    viewChangeLog: boolean;
};

export type Auth = {
    user: User;
    can: Can;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
