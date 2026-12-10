<?php
declare(strict_types=1);
namespace contentpowderdrift;

use customiesdevs\customies\block\component as B;
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\block\properties\{Box, Material, RenderMethod, TintMethod};
use pocketmine\math\{Vector3, AxisAlignedBB, RayTraceResult};
use pocketmine\block\{BlockIdentifier, BlockTypeInfo, BlockBreakInfo};
use pocketmine\item\ItemIdentifier;

final class PowderDrift extends \customiesdevs\customies\block\TraitBlock {
    public function __construct(int $id){

        parent::__construct(new BlockIdentifier($id), 'Powder Drift', new BlockTypeInfo(new BlockBreakInfo(1.0)));
        $this->addComponent(new B\DisplayNameComponent('Powder Drift'));
        $this->addComponent(new B\GeometryComponent('minecraft:geometry.full_block'));
        $this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'preview_powder_drift', RenderMethod::from('blend'), TintMethod::from('none'), 1, true, false)]));
        $this->addComponent(new B\CollisionBoxComponent(false));
        $this->addComponent(new B\SelectionBoxComponent(true, new Vector3(-8, 0, -8), new Vector3(16, 16, 16)));
        $this->addComponent(new B\LightDampeningComponent(1));
        $this->addComponent(new B\ReplaceableComponent());
        $this->addComponent(new B\MapColorComponent('#f0f8fc'));
        $this->addComponent(new B\DestructibleByMiningComponent(1));
    }
    protected function recalculateCollisionBoxes(): array {
        $result = [];
        return $this->rotatePhysicalBoxes($result);
    }
    public function isSolid(): bool { return $this->isFullCube(); }
    private function selectionBoxes(): array {
        $result = [new AxisAlignedBB(0, 0, 0, 1, 1, 1)];
        return $this->rotatePhysicalBoxes($result);
    }
    private function rotatePhysicalBoxes(array $boxes): array {
        $turns = 0;
        $out = [];
        foreach($boxes as $b){
            [$x,$z,$X,$Z] = [$b->minX,$b->minZ,$b->maxX,$b->maxZ];
            for($i=0;$i<$turns;++$i){ [$x,$z,$X,$Z] = [$z,1-$X,$Z,1-$x]; }
            $out[] = new AxisAlignedBB($x,$b->minY,$z,$X,$b->maxY,$Z);
        }
        return $out;
    }
    public function calculateIntercept(Vector3 $pos1, Vector3 $pos2): ?RayTraceResult {
        $nearest = null; $distance = INF;
        foreach($this->selectionBoxes() as $box){
            $hit = $box->offsetCopy($this->getPosition()->x, $this->getPosition()->y, $this->getPosition()->z)->calculateIntercept($pos1, $pos2);
            if($hit !== null && ($d = $hit->hitVector->distanceSquared($pos1)) < $distance){ $nearest = $hit; $distance = $d; }
        }
        return $nearest;
    }
    public function getLightLevel(): int {
        $result = 0;
        return $result;
    }
    public function getLightFilter(): int {
        $result = 1;
        return $result;
    }
    public function getFrictionFactor(): float {
        $result = 0.6;
        return $result;
    }
    public function canBeReplaced(): bool { return true; }
}
