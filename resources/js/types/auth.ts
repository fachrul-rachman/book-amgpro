export type Role = 'main_admin' | 'event_admin';

export type User = {
    id: number;
    name: string;
    role: Role;
};

export type Auth = {
    user: User | null;
};
