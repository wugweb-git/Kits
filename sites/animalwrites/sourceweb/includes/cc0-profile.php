<?php
/**
 * Animal Writes site layer for SourceWeb: what the CC0 photo finder (includes/enhance/cc0-images.php) searches for. SourceWeb
 * names no subject of its own, so on a fresh site the finder has no search words and attaches nothing; this profile gives it
 * the animals of this site's stories, the words that point to one animal, the categories' animals and the stray-dog searches,
 * all as they were in the plugin (sourceweb_cc0_nouns, sourceweb_cc0_category_query and sourceweb_cc0_queries, 0.4.1).
 *
 * @package animalwrites-sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The profile, in the shape of the filter sourceweb_cc0_profile.
 *
 * @return array
 */
function animalwrites_sourceweb_cc0_profile() {
	return array(
		// Animals named in titles: regex => query noun. Order matters (first match in the title wins by position).
		'nouns'            => array(
		'(?:stray|street|community|pet)?\s*(?:dogs?|pupp(?:y|ies)|canines?|strays)' => 'dog',
		'(?:cats?|kittens?)'                                => 'cat',
		'(?:cows?|cattle|calf|calves|bulls?|bullocks?|oxen|gaushalas?|bovines?)' => 'cow',
		'buffalo(?:es)?'                                     => 'buffalo',
		'goats?'                                             => 'goat',
		'sheep'                                              => 'sheep',
		'pigs?|piglets?'                                     => 'pig',
		'horses?|pon(?:y|ies)|mules?'                        => 'horse',
		'donkeys?'                                           => 'donkey',
		'camels?'                                            => 'camel',
		'elephants?|tuskers?|jumbos?|ivory'                        => 'elephant',
		'tigers?|tigress'                                    => 'tiger',
		'leopards?'                                          => 'leopard',
		'lions?|lioness'                                     => 'lion',
		'cheetahs?'                                          => 'cheetah',
		'sloth bears?|bears? cubs?|himalayan bears?'         => 'bear',
		'monkeys?|macaques?|langurs?|primates?'              => 'monkey',
		'snakes?|cobras?|pythons?|vipers?|kraits?'           => 'snake',
		'crocodiles?|gharials?|muggers?'                     => 'crocodile',
		'turtles?|tortoises?'                                => 'turtle',
		'peacocks?|peafowl|peahens?'                         => 'peacock',
		'parrots?|parakeets?'                                => 'parrot',
		'pigeons?'                                           => 'pigeon',
		'vultures?'                                          => 'vulture',
		'owls?'                                              => 'owl',
		'eagles?'                                            => 'eagle',
		'flamingos?'                                         => 'flamingo',
		'chickens?|chicks?|poultry|hens?|broilers?'                  => 'chicken',
		'birds?|avian'                                       => 'bird',
		'deer|chital|sambar|blackbucks?'                     => 'deer',
		'rhinos?|rhinoceros'                                 => 'rhinoceros',
		'wolf|wolves'                                        => 'wolf',
		'jackals?'                                           => 'jackal',
		'hyenas?'                                            => 'hyena',
		'wild boars?|boars?'                                 => 'wild boar',
		'nilgai'                                             => 'nilgai',
		'gaur|bison'                                         => 'gaur',
		'pangolins?'                                         => 'pangolin',
		'otters?'                                            => 'otter',
		'dolphins?'                                          => 'dolphin',
		'whales?'                                            => 'whale',
		'sharks?'                                            => 'shark',
		'fish(?:es)?'                                        => 'fish',
		'frogs?'                                             => 'frog',
		'lizards?|geckos?'                                   => 'lizard',
		'rabbits?'                                           => 'rabbit',
		'squirrels?'                                         => 'squirrel',
		'bees?|honeybees?'                                   => 'bee',
		'butterfl(?:y|ies)'                                  => 'butterfly',
		'rats?|rodents?'                                     => 'rat',
	),
		// Category slug => query, when the title names no animal.
		'category_queries' => array(
		'community-dogs'             => 'dog',
		'animal-birth-control'       => 'dog',
		'feeders-caregivers'         => 'dog',
		'rabies-public-health'       => 'dog',
		'adoption'                   => 'puppy',
		'pets-breeding'              => 'puppy',
		'cattle-gaushalas'           => 'cow',
		'transport-slaughter'        => 'cow',
		'wildlife'                   => 'wildlife',
		'birds'                      => 'bird',
		'performing-captive-animals' => 'elephant',
		'veterinary-care'            => 'dog',
		'disaster-rescue'            => 'dog',
	),
		// Words that point to one animal when the title names none: regex => noun.
		'hints'            => array(
			'/\b(rabi[ed]s|anti-rabies|dog[- ]bites?|animal bites?|bite cases?|sterili[sz]ation|abc programme)\b/i' => 'dog',
			'/\b(meat|dairy|milk|beef|bovine|jallikattu|kambala|slaughter\w*)\b/i' => 'cow',
			'/\b(poach\w*|wildlife|forest|tiger reserve|national park|sanctuary|zoo)\b/i' => 'wildlife',
		),
		// No animal named: the animals these stories are most often about (rotated by item, so neighbours differ).
		'rotation'         => array( 'dog', 'cow', 'cat', 'donkey', 'goat', 'buffalo' ),
		// A noun that stands for a group: the animals it expands to (rotated by item).
		'expand'           => array( 'wildlife' => array( 'elephant', 'tiger', 'leopard', 'deer', 'peacock', 'monkey' ) ),
		// Noun => the words that must appear in a result's title or tags (a noun not listed here is its own word, with a plural).
		'words'            => array(
			'dog'        => 'dogs?|pupp(?:y|ies)|canine',
			'puppy'      => 'pupp(?:y|ies)|dogs?',
			'cow'        => 'cows?|cattle|calf|calves|bulls?|oxen|zebu',
			'monkey'     => 'monkeys?|macaques?|langurs?',
			'bird'       => 'birds?',
			'peacock'    => 'peacocks?|peafowl|peahens?',
			'cat'        => 'cats?|kittens?',
			'rhinoceros' => 'rhinos?|rhinoceros',
			'turtle'     => 'turtles?|tortoises?',
			'deer'       => 'deer|chital|sambar|antelope',
		),
		// Stray and street dogs: the nouns it applies to, the title words and categories that say so, and the searches it adds.
		'stray'            => array(
			'nouns'      => array( 'dog', 'puppy' ),
			'title'      => '/\b(stray|street|community|abc|sterili[sz]|feed(?:er|ing)|rabies|bite)/i',
			'categories' => array( 'community-dogs', 'animal-birth-control', 'feeders-caregivers', 'rabies-public-health' ),
			'queries'    => array( 'stray dog', 'street dog' ),
		),
		// Pictures of injuries are allowed for items in this category (veterinary care).
		'injury_category'  => 'veterinary-care',
	);
}

add_filter(
	'sourceweb_cc0_profile',
	function ( $profile ) {
		return array_merge( (array) $profile, animalwrites_sourceweb_cc0_profile() );
	}
);
