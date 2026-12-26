<?php
declare(strict_types=1);

function emergency_worksite_pin(string $location):?array
{
    if(!preg_match('/^(?:(.+?)\s+@\s+)?([+-]?\d{1,2}(?:\.\d+)?)\s*,\s*([+-]?\d{1,3}(?:\.\d+)?)$/u',trim($location),$match)){
        if(str_contains($location,' @ ')||preg_match('/^[+-]?\d+(?:\.\d+)?\s*,/',trim($location))){
            throw new InvalidArgumentException('Enter the worksite pin as latitude, longitude.');
        }
        return null;
    }
    $latitude=(float)$match[2];
    $longitude=(float)$match[3];
    if($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180){
        throw new InvalidArgumentException('Enter a valid latitude and longitude for the worksite.');
    }
    return ['label'=>trim($match[1])?:'Registered worksite','latitude'=>$latitude,'longitude'=>$longitude,'pinned'=>true];
}

function emergency_location_key(string $name):string
{
    $name=mb_strtolower(trim($name));
    $name=preg_replace('/[^\pL\pM\pN]+/u',' ',$name)??$name;
    return trim(preg_replace('/(?: (?:dhaka|bangladesh))+$/u','',trim($name))??$name);
}

function emergency_resolve_worksite(string $location,array $areas):?array
{
    $pin=emergency_worksite_pin($location);
    if($pin!==null)return $pin;
    if(isset($areas[$location]))return ['label'=>$location,'pinned'=>false]+$areas[$location];
    $key=emergency_location_key($location);
    $aliases=[
        'bailey road'=>'Bailey Road Officers Colony',
        'baily road'=>'Bailey Road Officers Colony',
        'bailey road officers colony'=>'Bailey Road Officers Colony',
        'baily road officers colony'=>'Bailey Road Officers Colony',
        'bashundhara'=>'Bashundhara Residential Area',
        'bashundhara r a'=>'Bashundhara Residential Area',
        'bashundhara ra'=>'Bashundhara Residential Area',
    ];
    $alias=$aliases[$key]??null;
    if($alias!==null&&isset($areas[$alias]))return ['label'=>$alias,'pinned'=>false]+$areas[$alias];
    $matches=[];
    foreach($areas as $name=>$point){
        if(emergency_location_key((string)$name)===$key)$matches[$name]=$point;
    }
    if(count($matches)!==1)return null;
    $name=array_key_first($matches);
    return ['label'=>(string)$name,'pinned'=>false]+$matches[$name];
}
