<?php

declare(strict_types=1);

namespace ref\api\addonsmanager\tests;

use PHPUnit\Framework\TestCase;
use pocketmine\form\FormValidationException;
use pocketmine\player\Player;
use ref\api\addonsmanager\form\ToggleAddonsForm;

final class ToggleAddonsFormTest extends TestCase{

    /** @return array{ToggleAddonsForm, \ArrayObject<int, list<bool>>} */
    private function create() : array{
        $calls = new \ArrayObject();
        $form = new ToggleAddonsForm("Title", "Content", "Label", ["A", "B", "C"], [true, false, true], function(Player $player, array $checked) use ($calls) : void{
            $calls[] = $checked;
        });
        return [$form, $calls];
    }

    private function player() : Player{
        // Without the destructor, which needs a network session
        return new class extends Player{
            public function __construct(){}

            public function __destruct(){}
        };
    }

    public function testJson() : void{
        [$form] = $this->create();
        $json = $form->jsonSerialize();
        self::assertSame("custom_form", $json["type"]);
        self::assertSame(
            ["type" => "multiselect", "text" => "Label", "options" => ["A", "B", "C"], "default" => [0, 2]],
            $json["content"][1]
        );
    }

    public function testCheckedOptions() : void{
        [$form, $calls] = $this->create();
        $form->handleResponse($this->player(), [null, [1, 2]]);
        self::assertSame([[false, true, true]], $calls->getArrayCopy());
    }

    public function testNothingCheckedIsNull() : void{
        [$form, $calls] = $this->create();
        $form->handleResponse($this->player(), [null, null]);
        self::assertSame([[false, false, false]], $calls->getArrayCopy());
    }

    public function testClosedFormDoesNothing() : void{
        [$form, $calls] = $this->create();
        $form->handleResponse($this->player(), null);
        self::assertCount(0, $calls);
    }

    public function testInvalidResponsesAreRejected() : void{
        foreach(["text", [null], [null, "x"], [null, [3]], [null, ["0"]]] as $data){
            [$form] = $this->create();
            try{
                $form->handleResponse($this->player(), $data);
                self::fail("Accepted " . json_encode($data));
            }catch(FormValidationException){
                self::addToAssertionCount(1);
            }
        }
    }
}
