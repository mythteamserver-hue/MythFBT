<?php

namespace B2BMarket\ForumCore\Identity;

enum ForumRole: string
{
    case Member = 'member';
    case Moderator = 'moderator';
    case Admin = 'admin';
    case SuperAdmin = 'super_admin';
}
