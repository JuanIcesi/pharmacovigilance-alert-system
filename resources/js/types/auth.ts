
export interface User {
    id: number;
    name: string;
    username: string;
}

export interface LoginCredentials {
    username: string;
    password: string;
}

export interface LoginResponse {
    message: string;
    user: User;
}

export interface UserResponse {
    user: User;
}

export interface LogoutResponse {
    message: string;
}