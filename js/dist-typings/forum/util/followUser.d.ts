import User from 'flarum/common/models/User';
export declare function isFollowPending(user: User): boolean;
export declare function openFollowLevelModal(user: User): void;
export declare function followUser(user: User): Promise<void>;
