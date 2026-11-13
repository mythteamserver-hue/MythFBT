<?php

namespace B2BMarket\ForumCore\Identity;

interface ForumIdentity
{
    public function member(): ?ForumActor;

    public function administrator(): ?ForumActor;
}
