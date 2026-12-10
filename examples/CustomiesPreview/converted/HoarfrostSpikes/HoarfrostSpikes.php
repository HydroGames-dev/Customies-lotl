<?php
declare(strict_types=1);
namespace contenthoarfrostspikes;

use customiesdevs\customies\block\component as B;
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\block\properties\{Box, Material, RenderMethod, TintMethod};
use pocketmine\math\{Vector3, AxisAlignedBB, RayTraceResult};
use pocketmine\block\{BlockIdentifier, BlockTypeInfo, BlockBreakInfo};
use pocketmine\item\ItemIdentifier;

final class HoarfrostSpikes extends \customiesdevs\customies\block\TraitBlock {
    public function __construct(int $id){

        parent::__construct(new BlockIdentifier($id), 'Hoarfrost Spikes', new BlockTypeInfo(new BlockBreakInfo(1.0)));
        $this->addComponent(new B\DisplayNameComponent('Hoarfrost Spikes'));
        $this->addComponent(new B\GeometryComponent('geometry.preview.hoarfrost_spikes_32'));
        $this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'preview_hoarfrost', RenderMethod::from('opaque'), TintMethod::from('none'), 1, true, false)]));
        $this->addComponent((new B\CollisionBoxComponent())->addBoxes([Box::fromMinMax(new Vector3(1, 0, 1), new Vector3(5, 3, 5)), Box::fromMinMax(new Vector3(1.5, 3, 1.5), new Vector3(4.5, 6, 4.5)), Box::fromMinMax(new Vector3(2, 6, 2), new Vector3(4, 9, 4)), Box::fromMinMax(new Vector3(2.5, 9, 2.5), new Vector3(3.5, 12, 3.5)), Box::fromMinMax(new Vector3(6, 0, 1), new Vector3(10, 2, 5)), Box::fromMinMax(new Vector3(6.5, 2, 1.5), new Vector3(9.5, 4, 4.5)), Box::fromMinMax(new Vector3(7, 4, 2), new Vector3(9, 6, 4)), Box::fromMinMax(new Vector3(7.5, 6, 2.5), new Vector3(8.5, 8, 3.5)), Box::fromMinMax(new Vector3(11, 0, 1), new Vector3(15, 4, 5)), Box::fromMinMax(new Vector3(11.5, 4, 1.5), new Vector3(14.5, 8, 4.5)), Box::fromMinMax(new Vector3(12, 8, 2), new Vector3(14, 12, 4)), Box::fromMinMax(new Vector3(12.5, 12, 2.5), new Vector3(13.5, 16, 3.5)), Box::fromMinMax(new Vector3(1, 0, 6), new Vector3(5, 2, 10)), Box::fromMinMax(new Vector3(1.5, 2, 6.5), new Vector3(4.5, 4, 9.5)), Box::fromMinMax(new Vector3(2, 4, 7), new Vector3(4, 6, 9)), Box::fromMinMax(new Vector3(2.5, 6, 7.5), new Vector3(3.5, 8, 8.5)), Box::fromMinMax(new Vector3(6, 0, 6), new Vector3(10, 4, 10)), Box::fromMinMax(new Vector3(6.5, 4, 6.5), new Vector3(9.5, 8, 9.5)), Box::fromMinMax(new Vector3(7, 8, 7), new Vector3(9, 12, 9)), Box::fromMinMax(new Vector3(7.5, 12, 7.5), new Vector3(8.5, 16, 8.5)), Box::fromMinMax(new Vector3(11, 0, 7), new Vector3(15, 3, 11)), Box::fromMinMax(new Vector3(11.5, 3, 7.5), new Vector3(14.5, 6, 10.5)), Box::fromMinMax(new Vector3(12, 6, 8), new Vector3(14, 9, 10)), Box::fromMinMax(new Vector3(12.5, 9, 8.5), new Vector3(13.5, 12, 9.5)), Box::fromMinMax(new Vector3(1, 0, 11), new Vector3(5, 3, 15)), Box::fromMinMax(new Vector3(1.5, 3, 11.5), new Vector3(4.5, 6, 14.5)), Box::fromMinMax(new Vector3(2, 6, 12), new Vector3(4, 9, 14)), Box::fromMinMax(new Vector3(2.5, 9, 12.5), new Vector3(3.5, 12, 13.5)), Box::fromMinMax(new Vector3(6, 0, 11), new Vector3(10, 2, 15)), Box::fromMinMax(new Vector3(6.5, 2, 11.5), new Vector3(9.5, 4, 14.5)), Box::fromMinMax(new Vector3(7, 4, 12), new Vector3(9, 6, 14)), Box::fromMinMax(new Vector3(7.5, 6, 12.5), new Vector3(8.5, 8, 13.5))]));
        $this->addComponent(new B\SelectionBoxComponent(true, new Vector3(-8, 0, -8), new Vector3(16, 16, 16)));
        $this->addComponent(new B\DestructibleByMiningComponent(1));
        $this->addComponent(new B\LightDampeningComponent(0));
        $this->addComponent(new B\MapColorComponent('#bfe6f7'));
    }
    protected function recalculateCollisionBoxes(): array {
        $result = [new AxisAlignedBB(0.0625, 0, 0.0625, 0.3125, 0.1875, 0.3125), new AxisAlignedBB(0.09375, 0.1875, 0.09375, 0.28125, 0.375, 0.28125), new AxisAlignedBB(0.125, 0.375, 0.125, 0.25, 0.5625, 0.25), new AxisAlignedBB(0.15625, 0.5625, 0.15625, 0.21875, 0.75, 0.21875), new AxisAlignedBB(0.375, 0, 0.0625, 0.625, 0.125, 0.3125), new AxisAlignedBB(0.40625, 0.125, 0.09375, 0.59375, 0.25, 0.28125), new AxisAlignedBB(0.4375, 0.25, 0.125, 0.5625, 0.375, 0.25), new AxisAlignedBB(0.46875, 0.375, 0.15625, 0.53125, 0.5, 0.21875), new AxisAlignedBB(0.6875, 0, 0.0625, 0.9375, 0.25, 0.3125), new AxisAlignedBB(0.71875, 0.25, 0.09375, 0.90625, 0.5, 0.28125), new AxisAlignedBB(0.75, 0.5, 0.125, 0.875, 0.75, 0.25), new AxisAlignedBB(0.78125, 0.75, 0.15625, 0.84375, 1, 0.21875), new AxisAlignedBB(0.0625, 0, 0.375, 0.3125, 0.125, 0.625), new AxisAlignedBB(0.09375, 0.125, 0.40625, 0.28125, 0.25, 0.59375), new AxisAlignedBB(0.125, 0.25, 0.4375, 0.25, 0.375, 0.5625), new AxisAlignedBB(0.15625, 0.375, 0.46875, 0.21875, 0.5, 0.53125), new AxisAlignedBB(0.375, 0, 0.375, 0.625, 0.25, 0.625), new AxisAlignedBB(0.40625, 0.25, 0.40625, 0.59375, 0.5, 0.59375), new AxisAlignedBB(0.4375, 0.5, 0.4375, 0.5625, 0.75, 0.5625), new AxisAlignedBB(0.46875, 0.75, 0.46875, 0.53125, 1, 0.53125), new AxisAlignedBB(0.6875, 0, 0.4375, 0.9375, 0.1875, 0.6875), new AxisAlignedBB(0.71875, 0.1875, 0.46875, 0.90625, 0.375, 0.65625), new AxisAlignedBB(0.75, 0.375, 0.5, 0.875, 0.5625, 0.625), new AxisAlignedBB(0.78125, 0.5625, 0.53125, 0.84375, 0.75, 0.59375), new AxisAlignedBB(0.0625, 0, 0.6875, 0.3125, 0.1875, 0.9375), new AxisAlignedBB(0.09375, 0.1875, 0.71875, 0.28125, 0.375, 0.90625), new AxisAlignedBB(0.125, 0.375, 0.75, 0.25, 0.5625, 0.875), new AxisAlignedBB(0.15625, 0.5625, 0.78125, 0.21875, 0.75, 0.84375), new AxisAlignedBB(0.375, 0, 0.6875, 0.625, 0.125, 0.9375), new AxisAlignedBB(0.40625, 0.125, 0.71875, 0.59375, 0.25, 0.90625), new AxisAlignedBB(0.4375, 0.25, 0.75, 0.5625, 0.375, 0.875), new AxisAlignedBB(0.46875, 0.375, 0.78125, 0.53125, 0.5, 0.84375)];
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
        $result = 0;
        return $result;
    }
    public function getFrictionFactor(): float {
        $result = 0.6;
        return $result;
    }
}
