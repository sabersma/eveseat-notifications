<?php

/*
 * This file is part of SeAT
 *
 * Copyright (C) 2015 to present Leon Jacobs
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, write to the Free Software Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301 USA.
 */

namespace Seat\Notifications\Notifications\Structures\Mail;

use Illuminate\Notifications\Messages\MailMessage;
use Seat\Eveapi\Models\Character\CharacterNotification;
use Seat\Eveapi\Models\Sde\InvType;
use Seat\Eveapi\Models\Sde\MapDenormalize;
use Seat\Notifications\Notifications\AbstractMailNotification;
use Seat\Notifications\Traits\NotificationTools;

/**
 * Class StructureFuelAlert.
 *
 * @package Seat\Notifications\Notifications\Structures
 */
class StructureFuelAlert extends AbstractMailNotification
{
    use NotificationTools;

    /**
     * @var \Seat\Eveapi\Models\Character\CharacterNotification
     */
    private $notification;

    /**
     * StructureFuelAlert constructor.
     *
     * @param  \Seat\Eveapi\Models\Character\CharacterNotification  $notification
     */
    public function __construct(CharacterNotification $notification)
    {
        $this->notification = $notification;
    }

    /**
     * @param  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $system = MapDenormalize::find($this->notification->text['solarsystemID']);

        $type = InvType::find($this->notification->text['structureShowInfoData'][1]);

        $mail = (new MailMessage)
            ->subject('Structure Fuel Alert Notification!')
            ->line(
                sprintf('A structure (%s) is running low in fuel in the system %s (%s).',
                    $type->typeName,
                    $system->itemName,
                    number_format($system->security, 2))
            )
            ->line('Find bellow the remaining items :');

        if (!empty($this->notification->text['listOfTypesAndQty']) && is_array($this->notification->text['listOfTypesAndQty'])) {
            foreach ($this->notification->text['listOfTypesAndQty'] as $item) {
                // 检查 item 是否为数组且长度大于等于2
                if (is_array($item) && count($item) >= 2) {
                    $type = InvType::find($item[1]);
                    $quantity = $item[0];

                    $mail->line(
                        sprintf(' - %s : %d', $type->typeName, $quantity)
                    );
                }
            }
        }

        return $mail;
    }

    /**
     * @param  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        return $this->notification->text;
    }
}
